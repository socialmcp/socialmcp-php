<?php

// php examples/post-now.php "Shipped dark mode today"

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$social = new SocialMCP\Client(); // reads SOCIALMCP_API_KEY

$post = $social->posts->create(['text' => $argv[1] ?? 'Hello from the SocialMCP PHP SDK 👋']);

foreach ($post->targets as $target) {
    echo "{$target->network} ({$target->account}): {$target->status}\n";
}
