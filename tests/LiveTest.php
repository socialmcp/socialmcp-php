<?php

declare(strict_types=1);

namespace SocialMCP\Tests;

use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use SocialMCP\Client;
use SocialMCP\Exception\NotFoundException;

/**
 * Runs against a real SocialMCP API when SOCIALMCP_TEST_API_KEY is set (and SOCIALMCP_TEST_BASE_URL,
 * e.g. http://localhost:8787/api/v1). Schedules posts 30 days out and removes them: nothing goes live.
 */
final class LiveTest extends TestCase
{
    private Client $social;

    protected function setUp(): void
    {
        $key = getenv('SOCIALMCP_TEST_API_KEY');
        if (!\is_string($key) || $key === '') {
            self::markTestSkipped('Set SOCIALMCP_TEST_API_KEY (and SOCIALMCP_TEST_BASE_URL) to run the live tests.');
        }
        $baseUrl = getenv('SOCIALMCP_TEST_BASE_URL');
        $this->social = new Client(['apiKey' => $key, 'baseUrl' => \is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : null]);
    }

    public function testSchedulesFindsEditsCancelsAndDeletesAPost(): void
    {
        $social = $this->social;
        self::assertNotSame('', $social->me()->user->id);
        self::assertNotEmpty($social->networks->list());
        $accounts = $social->accounts->list();
        self::assertNotEmpty($accounts, 'the test user needs a connected account');
        $account = $accounts[0];

        // Clear what an earlier, interrupted run left behind.
        foreach ($social->posts->listAll(['status' => 'scheduled']) as $p) {
            if (str_starts_with($p->parts[0]->text ?? '', 'SDK live test')) {
                $social->posts->delete($p->id);
            }
        }

        $when = (new \DateTimeImmutable('+30 days', new \DateTimeZone('UTC')))->setTime((int) gmdate('H'), (int) gmdate('i'));
        $created = $social->posts->create([
            'text' => 'SDK live test (never published)',
            'accounts' => [$account->id],
            'scheduledAt' => $when,
        ]);
        self::assertSame('scheduled', $created->status);
        self::assertSame('api', $created->createdVia);
        self::assertSame($when->getTimestamp(), (new \DateTimeImmutable($created->scheduledAt))->getTimestamp());

        // The same idempotency key returns the same post (an hour later: posts on one account need space between them).
        $later = $when->modify('+1 hour');
        $params = [
            'text' => 'SDK live test 2',
            'accounts' => [$account->id],
            'scheduledAt' => $later,
            'idempotencyKey' => 'live-'.$created->id,
        ];
        $again = $social->posts->create($params);
        $repeat = $social->posts->create($params);
        self::assertSame($again->id, $repeat->id);

        try {
            // A second's margin: the server's clock and ours may differ a little.
            $beforeEdit = new \DateTimeImmutable('-1 second');
            $edited = $social->posts->update($created->id, ['text' => 'SDK live test, edited']);
            self::assertSame('SDK live test, edited', $edited->parts[0]->text);
            self::assertGreaterThanOrEqual($beforeEdit->getTimestamp(), (new \DateTimeImmutable($edited->updatedAt))->getTimestamp());

            // What changed since just before the edit includes the edited post.
            $changed = [];
            foreach ($social->posts->listAll(['updatedSince' => $beforeEdit]) as $p) {
                $changed[$p->id] = $p->parts[0]->text ?? null;
            }
            self::assertSame('SDK live test, edited', $changed[$created->id] ?? null);

            $found = [];
            foreach ($social->posts->listAll(['from' => $when->modify('-1 day'), 'to' => $when->modify('+1 day')]) as $p) {
                $found[] = $p->id;
            }
            self::assertContains($created->id, $found);

            self::assertSame('canceled', $social->posts->cancel($created->id)->status);
        } finally {
            foreach ([$created->id, $again->id] as $id) {
                $social->posts->delete($id);
            }
        }

        $this->expectException(NotFoundException::class);
        $social->posts->get($created->id);
    }

    public function testUploadsAnImageDirectlyAndStartsAnUploadLink(): void
    {
        // A 1×1 PNG.
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $direct = $this->social->media->upload(Utils::streamFor($png), ['filename' => 'dot.png', 'alt' => 'A dot']);
        self::assertSame('image/png', $direct->mime);
        self::assertSame('A dot', $direct->alt);

        $upload = $this->social->uploads->create(['size' => \strlen($png)]);
        self::assertSame(1, $upload->parts);
        self::assertStringStartsWith('http', $upload->uploadUrl);
    }

    public function testUploadsAVideoInPartsThroughAnUploadLink(): void
    {
        $video = $this->social->media->upload(__DIR__.'/fixtures/clip.mp4', ['alt' => 'One second of blue']);
        self::assertStringStartsWith('med_', $video->id);
        self::assertSame('video/mp4', $video->mime);
        self::assertSame(filesize(__DIR__.'/fixtures/clip.mp4'), $video->size);
        self::assertSame('One second of blue', $video->alt);
    }
}
