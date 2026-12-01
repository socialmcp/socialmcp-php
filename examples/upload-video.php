<?php

// php examples/upload-video.php demo.mp4 "A 30-second demo"

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

[, $file, $alt] = $argv + [1 => 'demo.mp4', 2 => null];

$social = new SocialMCP\Client();

$video = $social->media->upload($file, ['alt' => $alt]); // sent in parts, straight from disk
$post = $social->posts->create([
    'parts' => [['text' => 'New feature, quick demo 👇', 'mediaIds' => [$video->id]]],
    'postingTime' => 'next',
]);

echo "Scheduled {$post->id} for {$post->scheduledAt}\n";
