<?php

declare(strict_types=1);

namespace SocialMCP\Tests;

use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use SocialMCP\Client;
use SocialMCP\Exception\ApiConnectionException;
use SocialMCP\Exception\ApiException;
use SocialMCP\Exception\ApiTimeoutException;
use SocialMCP\Exception\AuthenticationException;
use SocialMCP\Exception\ConflictException;
use SocialMCP\Exception\InternalServerException;
use SocialMCP\Exception\NotFoundException;
use SocialMCP\Exception\RateLimitException;
use SocialMCP\Exception\SocialMCPException;
use SocialMCP\Exception\UnprocessableEntityException;
use SocialMCP\Model\Article;
use SocialMCP\Model\CreatedPost;
use SocialMCP\Model\Post;
use SocialMCP\Tests\Support\ClientUploadedFile;
use SocialMCP\Tests\Support\FakeApi;

/**
 * Runs the real client against a real HTTP server (tests/Support/fake-api.php); only the API is fake.
 */
final class ClientTest extends TestCase
{
    private static FakeApi $api;
    private Client $social;

    public static function setUpBeforeClass(): void
    {
        self::$api = new FakeApi();
    }

    public static function tearDownAfterClass(): void
    {
        self::$api->stop();
    }

    protected function setUp(): void
    {
        self::$api->reset();
        $this->social = new Client(['apiKey' => 'smcp_test', 'baseUrl' => self::$api->url, 'maxRetries' => 2]);
    }

    // Client

    public function testSendsTheApiKeyAndClientHeaders(): void
    {
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        $me = $this->social->me();
        self::assertSame('u1', $me->user->id);
        $h = self::$api->seen()[0];
        self::assertSame('Bearer smcp_test', $h->header('authorization'));
        self::assertSame('socialmcp-php/'.Client::VERSION, $h->header('user-agent'));
        self::assertSame('php/'.Client::VERSION, $h->header('x-socialmcp-client'));
        self::assertSame('application/json', $h->header('accept'));
    }

    public function testItsOwnAuthUserAgentAndClientHeadersWinOverDefaultHeaders(): void
    {
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        $social = new Client(['apiKey' => 'smcp_test', 'baseUrl' => self::$api->url, 'defaultHeaders' => [
            'authorization' => 'Bearer someone_else',
            'user-agent' => 'my-app/1.0',
            'X-SOCIALMCP-CLIENT' => 'other/9',
            'X-Request-Source' => 'billing-job',
        ]]);
        $social->me();
        $h = self::$api->seen()[0];
        self::assertSame('Bearer smcp_test', $h->header('authorization'));
        self::assertSame('socialmcp-php/'.Client::VERSION, $h->header('user-agent'));
        self::assertSame('php/'.Client::VERSION, $h->header('x-socialmcp-client'));
        self::assertSame('billing-job', $h->header('x-request-source'));
    }

    public function testReadsTheKeyAndBaseUrlFromTheEnvironment(): void
    {
        self::setEnv('SOCIALMCP_API_KEY', 'smcp_env');
        self::setEnv('SOCIALMCP_BASE_URL', self::$api->url);
        try {
            self::$api->on('GET', '/api/v1/settings', ['json' => ['timezone' => 'UTC']]);
            self::assertSame('UTC', (new Client())->settings->get()->timezone);
            self::assertSame('Bearer smcp_env', self::$api->seen()[0]->header('authorization'));
        } finally {
            self::setEnv('SOCIALMCP_API_KEY', null);
            self::setEnv('SOCIALMCP_BASE_URL', null);
        }
    }

    public function testExplainsAMissingApiKey(): void
    {
        self::setEnv('SOCIALMCP_API_KEY', null);
        $this->expectException(SocialMCPException::class);
        $this->expectExceptionMessageMatches('/SOCIALMCP_API_KEY.*section=developers/');
        new Client();
    }

    public function testNeverShowsTheApiKeyWhenTheClientIsDumped(): void
    {
        $social = new Client(['apiKey' => 'smcp_secret_123', 'baseUrl' => self::$api->url]);
        ob_start();
        var_dump($social);
        print_r($social->posts);
        $dump = (string) ob_get_clean();
        self::assertStringContainsString(self::$api->url, $dump);
        self::assertStringNotContainsString('smcp_secret_123', $dump);
    }

    public function testNoDumpOfTheClientCanShowTheApiKeyYetItStillSendsIt(): void
    {
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        $social = new Client(['apiKey' => 'smcp_secret_123', 'baseUrl' => self::$api->url]);
        $dumps = [
            // @: var_export warns about the client's circular references (its services point back to it).
            @var_export($social, true),
            @var_export($social->posts, true),
            print_r((array) $social, true),
            (string) json_encode($social),
            (string) json_encode((array) $social),
        ];
        foreach ($dumps as $dump) {
            self::assertStringNotContainsString('smcp_secret_123', $dump);
        }
        $copy = clone $social;
        self::assertSame('u1', $copy->me()->user->id);
        self::assertSame('Bearer smcp_secret_123', self::$api->seen()[0]->header('authorization'));
    }

    public function testNeverPutsTheApiKeyInAConnectionError(): void
    {
        $port = self::freePort();
        $social = new Client(['apiKey' => 'smcp_secret_123', 'baseUrl' => "http://127.0.0.1:{$port}/api/v1", 'maxRetries' => 0]);
        $e = self::catch(fn () => $social->me());
        self::assertInstanceOf(ApiConnectionException::class, $e);
        self::assertStringNotContainsString('smcp_secret_123', print_r($e, true));
    }

    public function testTrimsAKeyReadWithATrailingNewline(): void
    {
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        $social = new Client(['apiKey' => "smcp_test\n", 'baseUrl' => self::$api->url]);
        self::assertSame('u1', $social->me()->user->id);
        self::assertSame('Bearer smcp_test', self::$api->seen()[0]->header('authorization'));
    }

    public function testRejectsAKeyThatCannotGoInAHeaderWithoutRepeatingIt(): void
    {
        try {
            new Client(['apiKey' => "smcp_sec\nret", 'baseUrl' => self::$api->url]);
            self::fail('Expected an exception');
        } catch (SocialMCPException $e) {
            self::assertStringNotContainsString('smcp_sec', $e->getMessage());
            self::assertStringNotContainsString('smcp_sec', print_r($e, true));
        }
    }

    public function testExplainsTextThatIsNotUtf8WithoutSendingIt(): void
    {
        $e = self::catch(fn () => $this->social->posts->create(['text' => "Caf\xE9"]));
        self::assertStringContainsString('UTF-8', $e->getMessage());
        self::assertSame([], self::$api->seen());
    }

    // Resources

    public function testCallsEveryEndpointWithTheRightMethodPathQueryAndBody(): void
    {
        $api = self::$api;
        $api->on('GET', '/api/v1/networks', ['json' => ['networks' => [['id' => 'x', 'characterLimit' => 280]]]]);
        $api->on('PATCH', '/api/v1/settings', ['json' => ['timezone' => 'Europe/Paris']]);
        $api->on('GET', '/api/v1/accounts', ['json' => ['accounts' => [['id' => 'acc_1', 'postingTimes' => null]]]]);
        $api->on('PATCH', '/api/v1/accounts/acc_1', ['json' => ['id' => 'acc_1']]);
        $api->on('POST', '/api/v1/accounts/connect', ['json' => ['url' => 'https://c', 'expiresAt' => 'z']]);
        $api->on('PUT', '/api/v1/posting-times', ['json' => ['accounts' => [], 'moved' => 1, 'kept' => 0]]);
        $api->on('GET', '/api/v1/posting-times/open', ['json' => ['open' => [['at' => 'a', 'accountIds' => []]]]]);
        $api->on('GET', '/api/v1/posting-times/next', ['json' => ['next' => [['at' => 'b', 'accountIds' => ['acc_1']]]]]);
        $api->on('POST', '/api/v1/login-links', ['json' => ['url' => 'https://l', 'expiresAt' => 'z']]);
        $api->on('GET', '/api/v1/posts/pst_1', ['json' => self::post()]);
        $api->on('PATCH', '/api/v1/posts/pst_1', ['json' => self::post()]);
        $api->on('DELETE', '/api/v1/posts/pst_1', ['json' => ['deleted' => true, 'deletedFrom' => [], 'stillLive' => []]]);
        $api->on('POST', '/api/v1/posts/pst_1/cancel', ['json' => self::post(['status' => 'canceled'])]);
        $api->on('POST', '/api/v1/posts/pst_1/retry', ['json' => self::post()]);
        $api->on('POST', '/api/v1/media', ['status' => 201, 'json' => ['id' => 'med_1']]);
        $api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => ['id' => 'upl_1', 'parts' => 1]]);

        $s = $this->social;
        $networks = $s->networks->list();
        self::assertCount(1, $networks);
        self::assertSame(280, $networks[0]->characterLimit);
        self::assertSame('Europe/Paris', $s->settings->update(['timezone' => 'Europe/Paris'])->timezone);
        $accounts = $s->accounts->list();
        self::assertSame('acc_1', $accounts[0]->id);
        self::assertNull($accounts[0]->postingTimes);
        $s->accounts->update('acc_1', ['xLongPosts' => 'on']);
        self::assertSame('https://c', $s->accounts->connect('linkedin')->url);
        self::assertSame(1, $s->postingTimes->set(['times' => [['time' => '09:00', 'days' => ['mon']]]])->moved);
        self::assertCount(1, $s->postingTimes->open([
            'from' => new \DateTimeImmutable('2030-01-01 01:00:00', new \DateTimeZone('Europe/Paris')),
            'to' => '2030-01-08T00:00:00Z',
        ]));
        $next = $s->postingTimes->next(['accounts' => ['acc_1', 'acc_2'], 'units' => 3]);
        self::assertSame(['acc_1'], $next[0]->accountIds);
        $s->loginLinks->create(['path' => '/app/settings']);
        self::assertSame('pst_1', $s->posts->get('pst_1')->id);
        $s->posts->update('pst_1', ['text' => 'new', 'scheduledAt' => new \DateTimeImmutable('2030-02-01T10:00:00Z')]);
        self::assertTrue($s->posts->delete('pst_1', ['fromNetworks' => true])->deleted);
        self::assertSame('canceled', $s->posts->cancel('pst_1')->status);
        $s->posts->retry('pst_1');
        $s->media->create(['url' => 'https://example.com/a.png', 'alt' => 'A cat']);
        self::assertSame('upl_1', $s->uploads->create(['size' => 10])->id);

        $seen = $api->seen();
        self::assertSame([
            'GET /api/v1/networks',
            'PATCH /api/v1/settings',
            'GET /api/v1/accounts',
            'PATCH /api/v1/accounts/acc_1',
            'POST /api/v1/accounts/connect',
            'PUT /api/v1/posting-times',
            'GET /api/v1/posting-times/open?from=2030-01-01T00%3A00%3A00.000Z&to=2030-01-08T00%3A00%3A00Z',
            'GET /api/v1/posting-times/next?accounts=acc_1%2Cacc_2&units=3',
            'POST /api/v1/login-links',
            'GET /api/v1/posts/pst_1',
            'PATCH /api/v1/posts/pst_1',
            'DELETE /api/v1/posts/pst_1?fromNetworks=true',
            'POST /api/v1/posts/pst_1/cancel',
            'POST /api/v1/posts/pst_1/retry',
            'POST /api/v1/media',
            'POST /api/v1/uploads',
        ], array_map(static fn ($r) => $r->line(), $seen));
        self::assertSame(['timezone' => 'Europe/Paris'], $seen[1]->json());
        self::assertSame(['xLongPosts' => 'on'], $seen[3]->json());
        self::assertSame(['network' => 'linkedin'], $seen[4]->json());
        self::assertSame(['times' => [['time' => '09:00', 'days' => ['mon']]]], $seen[5]->json());
        self::assertSame(['path' => '/app/settings'], $seen[8]->json());
        self::assertSame(['text' => 'new', 'scheduledAt' => '2030-02-01T10:00:00.000Z'], $seen[10]->json());
        self::assertSame(['url' => 'https://example.com/a.png', 'alt' => 'A cat'], $seen[14]->json());
        self::assertSame(['size' => 10], $seen[15]->json());
        self::assertSame('application/json', $seen[1]->header('content-type'));
    }

    public function testCreatesAPostWithAGeneratedIdempotencyKeyAndIsoDates(): void
    {
        self::$api->on('POST', '/api/v1/posts', ['status' => 201, 'json' => self::post()]);
        $post = $this->social->posts->create([
            'text' => 'Shipped',
            'networks' => ['x'],
            'scheduledAt' => new \DateTime('2030-01-01 10:00:00', new \DateTimeZone('Europe/Berlin')),
        ]);
        self::assertInstanceOf(CreatedPost::class, $post);
        $body = self::$api->seen()[0]->json();
        self::assertSame('Shipped', $body['text']);
        self::assertSame(['x'], $body['networks']);
        self::assertSame('2030-01-01T09:00:00.000Z', $body['scheduledAt']);
        self::assertIsString($body['idempotencyKey']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $body['idempotencyKey']);
    }

    public function testKeepsAGivenIdempotencyKeyAndPassesPostingTimeNext(): void
    {
        self::$api->on('POST', '/api/v1/posts', ['status' => 201, 'json' => self::post()]);
        $this->social->posts->create(['text' => 'Hi', 'postingTime' => 'next', 'idempotencyKey' => 'mine']);
        self::assertSame(['text' => 'Hi', 'postingTime' => 'next', 'idempotencyKey' => 'mine'], self::$api->seen()[0]->json());
    }

    public function testPublishesAnXArticleTheTitleAndCoverGoBesideTheMarkdownTextAndOnThePartWhenEditing(): void
    {
        $article = ['text' => "# Why\n\nIt was **slow**.", 'article' => ['title' => 'How we cut our build time in half', 'cover' => 'med_cover']];
        self::$api->on('POST', '/api/v1/posts', ['status' => 201, 'json' => self::post([
            'kind' => 'article',
            'parts' => [$article + ['mediaIds' => ['med_cover']]],
            'targets' => [['id' => 'tgt_1', 'network' => 'x', 'status' => 'pending', 'parts' => [$article + ['mediaIds' => ['med_cover']]]]],
        ])]);
        self::$api->on('PATCH', '/api/v1/posts/pst_1', ['json' => self::post([
            'kind' => 'article',
            'parts' => [['text' => 'Shorter.', 'article' => ['title' => 'A new title']]],
        ])]);

        $created = $this->social->posts->create($article + ['networks' => ['x'], 'idempotencyKey' => 'k']);
        self::assertSame(
            '{"text":"# Why\\n\\nIt was **slow**.","article":{"title":"How we cut our build time in half","cover":"med_cover"},"networks":["x"],"idempotencyKey":"k"}',
            self::$api->seen()[0]->body,
        );
        self::assertSame('article', $created->kind);
        self::assertSame("# Why\n\nIt was **slow**.", $created->parts[0]->text);
        $sent = $created->parts[0]->article;
        self::assertInstanceOf(Article::class, $sent);
        self::assertSame('How we cut our build time in half', $sent->title);
        self::assertSame('med_cover', $sent->cover);
        self::assertSame('med_cover', $created->targets[0]->parts[0]->article?->cover);

        // No cover: it is left out of the body, never sent as null.
        $edited = $this->social->posts->update('pst_1', ['parts' => [['text' => 'Shorter.', 'article' => ['title' => 'A new title']]]]);
        self::assertSame('{"parts":[{"text":"Shorter.","article":{"title":"A new title"}}]}', self::$api->seen()[1]->body);
        $changed = $edited->parts[0]->article;
        self::assertInstanceOf(Article::class, $changed);
        self::assertSame('A new title', $changed->title);
        self::assertNull($changed->cover);
    }

    public function testAPartThatIsNotAnArticleHasNoArticleAndOlderServersStillParse(): void
    {
        // An older server sends no article, documents, articles or allowsArticles.
        self::$api->on('GET', '/api/v1/posts/pst_1', ['json' => self::post(['parts' => [['text' => 'hello', 'mediaIds' => []]]])]);
        self::$api->on('GET', '/api/v1/networks', ['json' => ['networks' => [
            ['id' => 'x', 'name' => 'X', 'characterLimit' => 280, 'threads' => true, 'maxImages' => 4, 'documents' => false, 'articles' => true],
            ['id' => 'linkedin', 'name' => 'LinkedIn', 'characterLimit' => 3000, 'threads' => false, 'maxImages' => 9, 'documents' => true, 'articles' => false],
            ['id' => 'old', 'name' => 'Old', 'characterLimit' => 300, 'threads' => true, 'maxImages' => 4],
        ]]]);
        self::$api->on('GET', '/api/v1/accounts', ['json' => ['accounts' => [
            ['id' => 'acc_1', 'network' => 'x', 'status' => 'active', 'x' => ['subscription' => 'Premium', 'longPosts' => 'auto', 'allowsLongPosts' => true, 'allowsArticles' => true]],
            ['id' => 'acc_2', 'network' => 'x', 'status' => 'active', 'x' => ['subscription' => null, 'longPosts' => 'auto', 'allowsLongPosts' => false]],
        ]]]);

        $post = $this->social->posts->get('pst_1');
        self::assertSame('post', $post->kind);
        self::assertNull($post->parts[0]->article);

        [$x, $linkedin, $old] = $this->social->networks->list();
        self::assertTrue($x->articles);
        self::assertFalse($x->documents);
        self::assertFalse($linkedin->articles);
        self::assertTrue($linkedin->documents);
        self::assertFalse($old->articles);
        self::assertFalse($old->documents);

        [$premium, $free] = $this->social->accounts->list();
        self::assertTrue($premium->x['allowsArticles'] ?? null);
        self::assertNull($free->x['allowsArticles'] ?? null);
    }

    public function testSendsAnEmptyAccountListAsIsSoItNeverMeansEveryAccount(): void
    {
        // Leaving accounts out means "default networks" / "every connected account": an empty list
        // must reach the API as [] (which it refuses), never be dropped.
        self::$api->on('POST', '/api/v1/posts', ['status' => 422, 'json' => ['error' => ['code' => 'invalid_request', 'message' => 'accounts']]]);
        self::$api->on('PUT', '/api/v1/posting-times', ['status' => 422, 'json' => ['error' => ['code' => 'invalid_request', 'message' => 'accounts']]]);
        self::catch(fn () => $this->social->posts->create(['text' => 'Hi', 'accounts' => [], 'networks' => [], 'idempotencyKey' => 'k']));
        self::catch(fn () => $this->social->postingTimes->set(['times' => [], 'accounts' => []]));
        $seen = self::$api->seen();
        self::assertSame('{"text":"Hi","accounts":[],"networks":[],"idempotencyKey":"k"}', $seen[0]->body);
        self::assertSame('{"times":[],"accounts":[]}', $seen[1]->body);
    }

    public function testParsesResponsesIntoTypedObjectsAndKeepsUnknownFields(): void
    {
        self::$api->on('POST', '/api/v1/posts', ['status' => 201, 'json' => self::post([
            'parts' => [['text' => 'hello', 'mediaIds' => ['med_1']]],
            'targets' => [['id' => 'tgt_1', 'network' => 'x', 'status' => 'pending', 'url' => null, 'error' => null, 'brandNew' => 1]],
            'alsoCreated' => [self::post(['id' => 'pst_2'])],
            'futureField' => ['nested' => true],
        ])]);
        $post = $this->social->posts->create(['text' => 'hello']);
        self::assertSame(['med_1'], $post->parts[0]->mediaIds);
        self::assertSame('x', $post->targets[0]->network);
        self::assertNull($post->targets[0]->url);
        self::assertSame(1, $post->targets[0]['brandNew']);
        self::assertSame('pst_2', $post->alsoCreated[0]->id);
        self::assertSame(['nested' => true], $post['futureField']);
        self::assertTrue(isset($post['futureField']));
        self::assertSame(['nested' => true], $post->toArray()['futureField']);
        $encoded = json_decode((string) json_encode($post), true);
        self::assertIsArray($encoded);
        self::assertSame('pst_1', $encoded['id']);
    }

    public function testListsOnePageWithFiltersAndListAllFollowsNextCursor(): void
    {
        self::$api->on('GET', '/api/v1/posts', ['query' => ['cursor' => null], 'json' => ['posts' => [self::post(['id' => 'a']), self::post(['id' => 'b'])], 'nextCursor' => 'c2']]);
        self::$api->on('GET', '/api/v1/posts', ['query' => ['cursor' => 'c2'], 'json' => ['posts' => [self::post(['id' => 'c'])], 'nextCursor' => null]]);

        $page = $this->social->posts->list(['status' => 'scheduled', 'limit' => 2]);
        self::assertSame('c2', $page->nextCursor);
        self::assertCount(2, $page->posts);

        $ids = [];
        foreach ($this->social->posts->listAll(['status' => ['failed', 'missed'], 'limit' => 2]) as $post) {
            self::assertInstanceOf(Post::class, $post);
            $ids[] = $post->id;
        }
        self::assertSame(['a', 'b', 'c'], $ids);
        self::assertSame(
            ['status=scheduled&limit=2', 'status=failed%2Cmissed&limit=2', 'status=failed%2Cmissed&limit=2&cursor=c2'],
            array_map(static fn ($r) => $r->query, self::$api->seen()),
        );
        self::assertSame(['a', 'b', 'c'], array_map(
            static fn (Post $p) => $p->id,
            iterator_to_array($this->social->posts->listAll(), false),
        ));
    }

    public function testListAllStopsOnAnEmptyNextCursor(): void
    {
        // Answers once: following the empty cursor would hit no route and throw.
        self::$api->on('GET', '/api/v1/posts', ['json' => ['posts' => [self::post(['id' => 'a'])], 'nextCursor' => '']], 1);
        $ids = array_map(static fn (Post $p) => $p->id, iterator_to_array($this->social->posts->listAll(), false));
        self::assertSame(['a'], $ids);
        self::assertCount(1, self::$api->seen());
    }

    public function testListsPostsChangedSinceATimeOnEveryPageAndReadsUpdatedAt(): void
    {
        self::$api->on('GET', '/api/v1/posts', ['query' => ['cursor' => null], 'json' => ['posts' => [self::post(['id' => 'a', 'updatedAt' => '2030-01-01T09:00:00.000Z'])], 'nextCursor' => 'c2']]);
        self::$api->on('GET', '/api/v1/posts', ['query' => ['cursor' => 'c2'], 'json' => ['posts' => [self::post(['id' => 'b', 'updatedAt' => '2030-01-01T09:05:00.000Z'])], 'nextCursor' => null]]);

        $since = new \DateTimeImmutable('2030-01-01 10:00:00', new \DateTimeZone('Europe/Paris'));
        $page = $this->social->posts->list(['updatedSince' => '2030-01-01T09:00:00Z']);
        self::assertSame('2030-01-01T09:00:00.000Z', $page->posts[0]->updatedAt);
        $posts = iterator_to_array($this->social->posts->listAll(['updatedSince' => $since, 'status' => ['published', 'failed']]), false);
        self::assertSame(['a', 'b'], array_map(static fn (Post $p) => $p->id, $posts));
        self::assertSame('2030-01-01T09:05:00.000Z', $posts[1]->updatedAt);
        self::assertSame([
            'updatedSince=2030-01-01T09%3A00%3A00Z',
            'updatedSince=2030-01-01T09%3A00%3A00.000Z&status=published%2Cfailed',
            'updatedSince=2030-01-01T09%3A00%3A00.000Z&status=published%2Cfailed&cursor=c2',
        ], array_map(static fn ($r) => $r->query, self::$api->seen()));
    }

    public function testAResponseMissingItsListIsAnErrorNotAnEmptyList(): void
    {
        // A proxy's page or an old server: "no list" must never read as "nothing there".
        self::$api->on('GET', '/api/v1/posts', ['json' => ['nextCursor' => null]]);
        self::$api->on('GET', '/api/v1/networks', ['json' => ['ok' => true]]);
        self::$api->on('GET', '/api/v1/accounts', ['json' => ['accounts' => null]]);
        self::$api->on('GET', '/api/v1/posting-times/open', ['json' => new \stdClass()]);
        self::$api->on('GET', '/api/v1/posting-times/next', ['json' => ['next' => 'soon']]);
        $calls = [
            'posts' => fn () => $this->social->posts->list(),
            'networks' => fn () => $this->social->networks->list(),
            'accounts' => fn () => $this->social->accounts->list(),
            'open' => fn () => $this->social->postingTimes->open(['from' => '2030-01-01T00:00:00Z', 'to' => '2030-01-02T00:00:00Z']),
            'next' => fn () => $this->social->postingTimes->next(['accounts' => ['acc_1']]),
        ];
        foreach ($calls as $list => $call) {
            $e = self::catch($call);
            self::assertSame(SocialMCPException::class, $e::class);
            self::assertStringContainsString("no {$list} list", $e->getMessage());
        }
    }

    // Errors

    public function testTurnsErrorBodiesIntoTypedExceptionsWithCodeMessageAndDetails(): void
    {
        self::$api->on('POST', '/api/v1/posts', ['status' => 422, 'json' => ['error' => [
            'code' => 'too_long',
            'message' => 'Too long for X (312/280).',
            'details' => ['network' => 'x', 'length' => 312],
        ]]]);
        try {
            $this->social->posts->create(['text' => str_repeat('x', 312)]);
            self::fail('Expected an exception');
        } catch (UnprocessableEntityException $e) {
            self::assertInstanceOf(ApiException::class, $e);
            self::assertInstanceOf(SocialMCPException::class, $e);
            self::assertSame(422, $e->status);
            self::assertSame(422, $e->getCode());
            self::assertSame('too_long', $e->errorCode);
            self::assertSame('too_long', $e->getErrorCode());
            self::assertSame('Too long for X (312/280).', $e->getMessage());
            self::assertSame(['network' => 'x', 'length' => 312], $e->details);
            self::assertSame('application/json', $e->getHeader('Content-Type'));
        }
        self::assertCount(1, self::$api->seen());
    }

    public function testMapsStatusesToClassesAndCopesWithABodyThatIsNotJson(): void
    {
        self::$api->on('GET', '/api/v1/me', ['status' => 401, 'json' => ['error' => ['code' => 'invalid_api_key', 'message' => 'Bad key']]]);
        self::$api->on('GET', '/api/v1/posts/nope', ['status' => 404, 'raw' => 'Not here']);
        self::$api->on('POST', '/api/v1/posts/pst_1/cancel', ['status' => 409, 'json' => ['error' => ['code' => 'already_published', 'message' => 'Too late']]]);
        self::$api->on('GET', '/api/v1/settings', ['status' => 418, 'json' => ['error' => ['code' => 'teapot', 'message' => 'Short and stout']]]);

        $e = self::catch(fn () => $this->social->me());
        self::assertInstanceOf(AuthenticationException::class, $e);
        $e = self::catch(fn () => $this->social->posts->get('nope'));
        self::assertInstanceOf(NotFoundException::class, $e);
        self::assertSame('unknown', $e->errorCode);
        self::assertSame('Not here', $e->getMessage());
        self::assertInstanceOf(ConflictException::class, self::catch(fn () => $this->social->posts->cancel('pst_1')));
        $e = self::catch(fn () => $this->social->settings->get());
        self::assertInstanceOf(ApiException::class, $e);
        self::assertSame(ApiException::class, $e::class);
        self::assertSame('teapot', $e->errorCode);
    }

    public function testASuccessBodyThatIsNotJsonIsTheBaseErrorAndIsNotRetried(): void
    {
        self::$api->on('GET', '/api/v1/me', ['raw' => '<html>Sign in to the Wi-Fi</html>']);
        $e = self::catch(fn () => $this->social->me());
        self::assertSame(SocialMCPException::class, $e::class);
        self::assertStringContainsString('not JSON', $e->getMessage());
        self::assertCount(1, self::$api->seen());
    }

    // Retries

    public function testRetries503AndHonoursRetryAfterSendingTheSameIdempotencyKey(): void
    {
        self::$api->on('POST', '/api/v1/posts', ['status' => 503, 'json' => ['error' => ['code' => 'busy', 'message' => 'Busy']], 'headers' => ['Retry-After' => '0']], 1);
        self::$api->on('POST', '/api/v1/posts', ['status' => 201, 'json' => self::post()]);
        $started = microtime(true);
        $this->social->posts->create(['text' => 'Hi']);
        self::assertLessThan(0.4, microtime(true) - $started);
        $seen = self::$api->seen();
        self::assertCount(2, $seen);
        self::assertSame($seen[0]->json()['idempotencyKey'], $seen[1]->json()['idempotencyKey']);
    }

    public function testWaitsAsLongAsRetryAfterSays(): void
    {
        self::$api->on('GET', '/api/v1/me', ['status' => 503, 'headers' => ['Retry-After' => '1']], 1);
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        $started = microtime(true);
        $this->social->me();
        self::assertGreaterThanOrEqual(0.95, microtime(true) - $started);
    }

    public function testFallsBackToBackoffWhenRetryAfterIsNotAFiniteNumber(): void
    {
        // 1e999 reads as infinity: honouring it would mean the 60-second cap, not a short backoff.
        self::$api->on('GET', '/api/v1/me', ['status' => 503, 'headers' => ['Retry-After' => '1e999']], 1);
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        $started = microtime(true);
        self::assertSame('u1', $this->social->me()->user->id);
        self::assertLessThan(3, microtime(true) - $started);
        self::assertCount(2, self::$api->seen());
    }

    public function testGivesUpAfterMaxRetriesWithTheLastError(): void
    {
        self::$api->on('GET', '/api/v1/me', ['status' => 500, 'json' => ['error' => ['code' => 'internal', 'message' => 'Oops']], 'headers' => ['Retry-After' => '0']]);
        self::assertInstanceOf(InternalServerException::class, self::catch(fn () => $this->social->me()));
        self::assertCount(3, self::$api->seen());
    }

    public function testNeverRetries429Or422(): void
    {
        self::$api->on('POST', '/api/v1/posts', ['status' => 429, 'json' => ['error' => ['code' => 'daily_limit', 'message' => 'Limit']]], 1);
        self::$api->on('POST', '/api/v1/posts', ['status' => 422, 'json' => ['error' => ['code' => 'too_long', 'message' => 'Long']]], 1);
        self::assertInstanceOf(RateLimitException::class, self::catch(fn () => $this->social->posts->create(['text' => 'Hi'])));
        self::assertInstanceOf(UnprocessableEntityException::class, self::catch(fn () => $this->social->posts->create(['text' => 'Hi'])));
        self::assertCount(2, self::$api->seen());
    }

    public function testRetriesADroppedConnectionThenReportsIt(): void
    {
        self::$api->on('GET', '/api/v1/me', ['action' => 'drop']);
        $e = self::catch(fn () => $this->social->me(['maxRetries' => 1]));
        self::assertInstanceOf(ApiConnectionException::class, $e);
        self::assertNotInstanceOf(ApiTimeoutException::class, $e);
        self::assertCount(2, self::$api->seen());
    }

    public function testRecoversFromADroppedConnection(): void
    {
        self::$api->on('GET', '/api/v1/me', ['action' => 'drop'], 1);
        self::$api->on('GET', '/api/v1/me', ['json' => ['user' => ['id' => 'u1']]]);
        self::assertSame('u1', $this->social->me()->user->id);
        self::assertCount(2, self::$api->seen());
    }

    public function testTimesOut(): void
    {
        self::$api->on('GET', '/api/v1/me', ['action' => 'hang']);
        $started = microtime(true);
        $e = self::catch(fn () => $this->social->me(['timeout' => 0.2, 'maxRetries' => 0]));
        self::assertInstanceOf(ApiTimeoutException::class, $e);
        self::assertLessThan(2, microtime(true) - $started);
    }

    public function testTheTimeoutCoversTheBodyNotJustTheHeaders(): void
    {
        self::$api->on('GET', '/api/v1/me', ['action' => 'stall', 'json' => ['user' => ['id' => 'u1', 'name' => str_repeat('a', 100)]]]);
        $started = microtime(true);
        $e = self::catch(fn () => $this->social->me(['timeout' => 0.3, 'maxRetries' => 0]));
        self::assertInstanceOf(ApiTimeoutException::class, $e);
        self::assertLessThan(2, microtime(true) - $started);
    }

    // media->upload

    public function testSendsAnImageAsMultipartWithAltText(): void
    {
        self::$api->on('POST', '/api/v1/media', ['status' => 201, 'json' => ['id' => 'med_img', 'mime' => 'image/png', 'size' => 4, 'alt' => 'Logo']]);
        $file = sys_get_temp_dir().'/logo-'.bin2hex(random_bytes(4)).'.png';
        file_put_contents($file, "\x89PNG");
        try {
            $media = $this->social->media->upload($file, ['alt' => 'Logo']);
        } finally {
            unlink($file);
        }
        self::assertSame('med_img', $media->id);
        self::assertSame('Logo', $media->alt);
        $s = self::$api->seen()[0];
        self::assertSame('Bearer smcp_test', $s->header('authorization'));
        self::assertMatchesRegularExpression('/^multipart\/form-data; boundary=/', (string) $s->header('content-type'));
        self::assertStringContainsString('name="file"; filename="'.basename($file).'"', $s->body);
        self::assertStringContainsString('Content-Type: image/png', $s->body);
        self::assertStringContainsString("\x89PNG", $s->body);
        self::assertStringContainsString('name="alt"', $s->body);
        self::assertStringContainsString('Logo', $s->body);
    }

    public function testSendsAVideoInPartsToTheUploadLinkWithoutTheApiKeyThenCompletes(): void
    {
        $size = 25;
        $origin = self::$api->origin;
        self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
            'id' => 'upl_1', 'mediaId' => 'med_vid', 'size' => $size, 'partSize' => 10, 'parts' => 3,
            'uploadUrl' => "{$origin}/u/upl_1", 'expiresAt' => 'z',
        ]]);
        self::$api->on('PUT', '/u/upl_1/parts/2', ['status' => 503, 'json' => ['error' => ['code' => 'busy', 'message' => 'Busy']], 'headers' => ['Retry-After' => '0']], 1);
        self::$api->on('PUT', '#^/u/upl_1/parts/\d$#', ['json' => ['ok' => true]]);
        self::$api->on('POST', '/u/upl_1/complete', ['json' => ['id' => 'med_vid', 'mime' => 'video/mp4', 'size' => $size, 'alt' => 'Demo', 'durationSeconds' => 30.5]]);

        $bytes = implode('', array_map('chr', range(0, $size - 1)));
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        fwrite($stream, $bytes);
        rewind($stream);
        $media = $this->social->media->upload($stream, ['filename' => 'demo.mp4', 'alt' => 'Demo']);
        self::assertSame('med_vid', $media->id);
        self::assertSame(30.5, $media->durationSeconds);
        self::assertTrue(\is_resource($stream), 'a stream the caller opened stays open');

        $seen = self::$api->seen();
        self::assertSame(['size' => $size, 'alt' => 'Demo'], $seen[0]->json());
        self::assertSame('Bearer smcp_test', $seen[0]->header('authorization'));
        $parts = array_values(array_filter($seen, static fn ($s) => $s->method === 'PUT'));
        self::assertSame(['/u/upl_1/parts/1', '/u/upl_1/parts/2', '/u/upl_1/parts/2', '/u/upl_1/parts/3'], array_map(static fn ($p) => $p->path, $parts));
        foreach ($parts as $p) {
            self::assertNull($p->header('authorization'));
            self::assertNull($p->header('x-socialmcp-client'));
            self::assertSame('application/octet-stream', $p->header('content-type'));
        }
        self::assertSame(substr($bytes, 0, 10), $parts[0]->body);
        self::assertSame(substr($bytes, 10, 10), $parts[1]->body);
        self::assertSame(substr($bytes, 10, 10), $parts[2]->body, 'a failed part is sent again in full');
        self::assertSame(substr($bytes, 20, 5), $parts[3]->body);
        $complete = $seen[\count($seen) - 1];
        self::assertSame('POST /u/upl_1/complete', $complete->line());
        self::assertNull($complete->header('authorization'));
    }

    public function testSendsAnImageOver5MbThroughTheUploadLink(): void
    {
        $origin = self::$api->origin;
        $size = 5 * 1024 * 1024 + 1;
        self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
            'id' => 'upl_2', 'mediaId' => 'med_big', 'size' => $size, 'partSize' => 8 * 1024 * 1024, 'parts' => 1,
            'uploadUrl' => "{$origin}/u/upl_2", 'expiresAt' => 'z',
        ]]);
        self::$api->on('PUT', '/u/upl_2/parts/1', ['json' => new \stdClass()]);
        self::$api->on('POST', '/u/upl_2/complete', ['json' => ['id' => 'med_big', 'mime' => 'image/png', 'size' => $size, 'alt' => null]]);

        $media = $this->social->media->upload(Utils::streamFor(str_repeat("\0", $size)), ['filename' => 'big.png']);
        self::assertSame('med_big', $media->id);
        $seen = self::$api->seen();
        self::assertSame(['size' => $size], $seen[0]->json());
        self::assertSame($size, \strlen($seen[1]->body));
    }

    public function testSendsAFrameworkUploadByItsOriginalNameSoASmallVideoGoesThroughTheUploadLink(): void
    {
        // Laravel's and Symfony's UploadedFile: an SplFileInfo whose path is a temporary file with no
        // extension; the name the user's file had comes from getClientOriginalName().
        $tmp = (string) tempnam(sys_get_temp_dir(), 'php');
        file_put_contents($tmp, 'tiny video');
        $origin = self::$api->origin;
        self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
            'id' => 'upl_4', 'mediaId' => 'med_4', 'size' => 10, 'partSize' => 10, 'parts' => 1,
            'uploadUrl' => "{$origin}/u/upl_4", 'expiresAt' => 'z',
        ]]);
        self::$api->on('PUT', '/u/upl_4/parts/1', ['json' => new \stdClass()]);
        self::$api->on('POST', '/u/upl_4/complete', ['json' => ['id' => 'med_4', 'mime' => 'video/quicktime']]);
        try {
            $media = $this->social->media->upload(new ClientUploadedFile($tmp, 'Holiday clip.MOV'));
        } finally {
            unlink($tmp);
        }
        self::assertSame('med_4', $media->id);
        self::assertSame(['POST /api/v1/uploads', 'PUT /u/upl_4/parts/1', 'POST /u/upl_4/complete'], array_map(static fn ($r) => $r->line(), self::$api->seen()));
        self::assertSame('tiny video', self::$api->seen()[1]->body);
    }

    public function testSendsASmallVideoWithAGenericContentTypeThroughTheUploadLink(): void
    {
        // A browser's application/octet-stream (from getClientMimeType(), say) says nothing: the name decides.
        $origin = self::$api->origin;
        self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
            'id' => 'upl_6', 'mediaId' => 'med_6', 'size' => 4, 'partSize' => 10, 'parts' => 1,
            'uploadUrl' => "{$origin}/u/upl_6", 'expiresAt' => 'z',
        ]]);
        self::$api->on('PUT', '/u/upl_6/parts/1', ['json' => new \stdClass()]);
        self::$api->on('POST', '/u/upl_6/complete', ['json' => ['id' => 'med_6', 'mime' => 'video/quicktime']]);
        $media = $this->social->media->upload(Utils::streamFor('moov'), ['filename' => 'clip.MOV', 'contentType' => 'application/octet-stream']);
        self::assertSame('med_6', $media->id);
        self::assertSame('POST /api/v1/uploads', self::$api->seen()[0]->line());
    }

    public function testKeepsASpecificContentTypeItIsGiven(): void
    {
        self::$api->on('POST', '/api/v1/media', ['status' => 201, 'json' => ['id' => 'med_7']]);
        $this->social->media->upload(Utils::streamFor('GIF8'), ['filename' => 'anim.bin', 'contentType' => 'image/gif']);
        self::assertStringContainsString('Content-Type: image/gif', self::$api->seen()[0]->body);
    }

    public function testNamesAFrameworkImageUploadByItsOriginalName(): void
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'php');
        file_put_contents($tmp, "\x89PNG");
        self::$api->on('POST', '/api/v1/media', ['status' => 201, 'json' => ['id' => 'med_5']]);
        try {
            $this->social->media->upload(new ClientUploadedFile($tmp, 'Screenshot 2026-12-01 at 09.00.00.png'));
        } finally {
            unlink($tmp);
        }
        $body = self::$api->seen()[0]->body;
        self::assertStringContainsString('filename="Screenshot 2026-12-01 at 09.00.00.png"', $body);
        self::assertStringContainsString('Content-Type: image/png', $body);
    }

    public function testSendsAnExplicitVideoContentTypeAsAVideoWhateverTheName(): void
    {
        $origin = self::$api->origin;
        self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
            'id' => 'upl_8', 'mediaId' => 'med_8', 'size' => 4, 'partSize' => 10, 'parts' => 1,
            'uploadUrl' => "{$origin}/u/upl_8", 'expiresAt' => 'z',
        ]]);
        self::$api->on('PUT', '/u/upl_8/parts/1', ['json' => new \stdClass()]);
        self::$api->on('POST', '/u/upl_8/complete', ['json' => ['id' => 'med_8', 'mime' => 'video/mp4']]);
        $media = $this->social->media->upload(Utils::streamFor('ftyp'), ['filename' => 'recording.bin', 'contentType' => 'Video/MP4']);
        self::assertSame('med_8', $media->id);
        self::assertSame(['POST /api/v1/uploads', 'PUT /u/upl_8/parts/1', 'POST /u/upl_8/complete'], array_map(static fn ($r) => $r->line(), self::$api->seen()));
    }

    public function testRefusesAnEmptyFileBeforeAnyRequest(): void
    {
        $file = sys_get_temp_dir().'/empty-'.bin2hex(random_bytes(4)).'.mp4';
        file_put_contents($file, '');
        try {
            $e = self::catch(fn () => $this->social->media->upload($file));
        } finally {
            unlink($file);
        }
        self::assertSame(SocialMCPException::class, $e::class);
        self::assertStringContainsString('empty', $e->getMessage());
        self::assertSame([], self::$api->seen());
    }

    public function testRefusesAnUploadLinkThatDoesNotFitTheFile(): void
    {
        $origin = self::$api->origin;
        $links = [
            ['size' => 24, 'partSize' => 10, 'parts' => 3],  // another file's size
            ['size' => 25, 'partSize' => 10, 'parts' => 2],  // the last 5 bytes would be cut
            ['size' => 25, 'partSize' => 0, 'parts' => 3],   // no part size
        ];
        foreach ($links as $i => $link) {
            self::$api->reset();
            self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => $link + [
                'id' => "upl_{$i}", 'mediaId' => "med_{$i}", 'uploadUrl' => "{$origin}/u/upl_{$i}", 'expiresAt' => 'z',
            ]]);
            self::$api->on('PUT', '#^/u/#', ['json' => new \stdClass()]);
            self::$api->on('POST', '#^/u/#', ['json' => ['id' => "med_{$i}"]]);
            $e = self::catch(fn () => $this->social->media->upload(Utils::streamFor(str_repeat('v', 25)), ['filename' => 'clip.mp4']));
            self::assertSame(SocialMCPException::class, $e::class);
            self::assertStringContainsString("doesn't fit this file (25 bytes)", $e->getMessage());
            self::assertSame(['POST /api/v1/uploads'], array_map(static fn ($r) => $r->line(), self::$api->seen()));
        }
    }

    public function testGivesEachVideoPartTenMinutesUnlessTheUploadHasItsOwnTimeout(): void
    {
        $origin = self::$api->origin;
        $answer = function () use ($origin): void {
            self::$api->reset();
            self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
                'id' => 'upl_9', 'mediaId' => 'med_9', 'size' => 4, 'partSize' => 10, 'parts' => 1,
                'uploadUrl' => "{$origin}/u/upl_9", 'expiresAt' => 'z',
            ]]);
            self::$api->on('PUT', '/u/upl_9/parts/1', ['delay' => 0.6, 'json' => new \stdClass()]);
            self::$api->on('POST', '/u/upl_9/complete', ['delay' => 0.6, 'json' => ['id' => 'med_9']]);
        };
        // A slow connection takes longer than the client's timeout: a part still gets its 10 minutes.
        $social = new Client(['apiKey' => 'smcp_test', 'baseUrl' => self::$api->url, 'timeout' => 0.3, 'maxRetries' => 0]);
        $answer();
        self::assertSame('med_9', $social->media->upload(Utils::streamFor('moov'), ['filename' => 'clip.mov'])->id);
        // A timeout passed for this upload holds for its parts too.
        $answer();
        $e = self::catch(fn () => $this->social->media->upload(Utils::streamFor('moov'), ['filename' => 'clip.mov', 'timeout' => 0.3, 'maxRetries' => 0]));
        self::assertInstanceOf(ApiTimeoutException::class, $e);
        self::assertSame(['POST /api/v1/uploads', 'PUT /u/upl_9/parts/1'], array_map(static fn ($r) => $r->line(), self::$api->seen()));
    }

    public function testAnUploadLinkNeverShowsInADumpOfTheUpload(): void
    {
        $link = self::$api->origin.'/u/upl_secret_link';
        self::$api->on('POST', '/api/v1/uploads', ['status' => 201, 'json' => [
            'id' => 'upl_s', 'mediaId' => 'med_s', 'size' => 4, 'partSize' => 10, 'parts' => 1, 'uploadUrl' => $link, 'expiresAt' => 'z',
        ]]);
        $upload = $this->social->uploads->create(['size' => 4]);
        ob_start();
        var_dump($upload);
        print_r($upload);
        $dump = (string) ob_get_clean();
        self::assertStringContainsString('upl_s', $dump);
        self::assertStringNotContainsString('upl_secret_link', $dump);
        self::assertSame($link, $upload->uploadUrl);
    }

    public function testExplainsAFileThatIsNotThere(): void
    {
        $this->expectException(SocialMCPException::class);
        $this->expectExceptionMessage("Can't read a file at /no/such/file.png");
        $this->social->media->upload('/no/such/file.png');
    }

    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private static function post(array $over = []): array
    {
        return $over + [
            'id' => 'pst_1',
            'status' => 'scheduled',
            'kind' => 'post',
            'parts' => [['text' => 'hello']],
            'scheduledAt' => '2030-01-01T09:00:00.000Z',
            'slotAt' => null,
            'splitFrom' => null,
            'publishedAt' => null,
            'createdVia' => 'api',
            'createdByAgent' => null,
            'needsApproval' => false,
            'targets' => [],
        ];
    }

    /**
     * @param callable(): mixed $fn
     */
    private static function catch(callable $fn): SocialMCPException
    {
        try {
            $fn();
        } catch (SocialMCPException $e) {
            return $e;
        }
        self::fail('Expected an exception');
    }

    private static function freePort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);
        $name = (string) stream_socket_get_name($server, false);
        fclose($server);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    private static function setEnv(string $name, ?string $value): void
    {
        if ($value === null) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        } else {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }
    }
}
