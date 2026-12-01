<?php

// Put a thread in your next open posting slot.
// php examples/queue-a-thread.php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$social = new SocialMCP\Client();

$post = $social->posts->create([
    'parts' => [
        ['text' => 'Three things we learned shipping our first 100 releases 🧵'],
        ['text' => '1. Small releases are easier to roll back.'],
        ['text' => '2. Changelogs are marketing. Write them for people.'],
        ['text' => '3. Post about every release. Nobody sees the ones you don’t.'],
    ],
    'postingTime' => 'next',
]);

echo "Queued for {$post->scheduledAt}\n";
