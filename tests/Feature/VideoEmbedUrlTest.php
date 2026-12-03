<?php

use App\Models\Video;

test('a youtube watch url is converted to an embeddable url', function () {
    $video = new Video(['url' => 'https://www.youtube.com/watch?v=abc123XYZ']);

    expect($video->embedUrl())->toBe('https://www.youtube.com/embed/abc123XYZ');
});

test('a youtu.be short url is converted to an embeddable url', function () {
    $video = new Video(['url' => 'https://youtu.be/abc123XYZ']);

    expect($video->embedUrl())->toBe('https://www.youtube.com/embed/abc123XYZ');
});

test('a vimeo url is converted to an embeddable url', function () {
    $video = new Video(['url' => 'https://vimeo.com/123456789']);

    expect($video->embedUrl())->toBe('https://player.vimeo.com/video/123456789');
});

test('a url from a host that is not a video platform is not embedded', function (string $url) {
    $video = new Video(['url' => $url]);

    expect($video->embedUrl())->toBe('');
})->with([
    'another site' => 'https://example.com/my-video',
    'plain http file' => 'http://intranet.example.com/videos/treinamento.mp4',
    'youtube only in the query string' => 'https://evil.example.com/?next=youtube.com/watch?v=abc123',
    'youtube as a subdomain of another site' => 'https://www.youtube.com.evil.example.com/watch?v=abc123',
    'lookalike vimeo host' => 'https://notvimeo.com/123456789',
    'youtube url without a video id' => 'https://www.youtube.com/watch',
    'youtube id with unsafe characters' => 'https://www.youtube.com/watch?v=abc%22%3E%3Cscript%3E',
]);

test('the allowed youtube and vimeo url shapes are all converted', function (string $url, string $embed) {
    expect((new Video(['url' => $url]))->embedUrl())->toBe($embed);
})->with([
    'mobile youtube' => ['https://m.youtube.com/watch?v=abc123XYZ', 'https://www.youtube.com/embed/abc123XYZ'],
    'youtube with extra query' => ['https://www.youtube.com/watch?v=abc123XYZ&t=30s', 'https://www.youtube.com/embed/abc123XYZ'],
    'youtube embed link' => ['https://www.youtube.com/embed/abc123XYZ', 'https://www.youtube.com/embed/abc123XYZ'],
    'youtube shorts' => ['https://www.youtube.com/shorts/abc123XYZ', 'https://www.youtube.com/embed/abc123XYZ'],
    'youtube-nocookie embed' => ['https://www.youtube-nocookie.com/embed/abc123XYZ', 'https://www.youtube.com/embed/abc123XYZ'],
    'youtu.be with a timestamp' => ['https://youtu.be/abc123XYZ?t=10', 'https://www.youtube.com/embed/abc123XYZ'],
    'http scheme is accepted but the embed is https' => ['http://youtu.be/abc123XYZ', 'https://www.youtube.com/embed/abc123XYZ'],
    'player.vimeo.com' => ['https://player.vimeo.com/video/123456789', 'https://player.vimeo.com/video/123456789'],
    'unlisted vimeo with its hash' => ['https://vimeo.com/123456789/abcdef0123', 'https://player.vimeo.com/video/123456789?h=abcdef0123'],
    'player.vimeo.com with the h parameter' => ['https://player.vimeo.com/video/123456789?h=abcdef0123', 'https://player.vimeo.com/video/123456789?h=abcdef0123'],
]);

test('a url that is not http or https never reaches the iframe src', function (string $url) {
    $video = new Video(['url' => $url]);

    expect($video->embedUrl())->toBe('');
})->with([
    'javascript' => 'javascript:alert(document.cookie)',
    'javascript in capitals' => 'JAVASCRIPT:alert(1)',
    'javascript after a space' => ' javascript:alert(1)',
    'data' => 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
    'ftp' => 'ftp://servidor.exemplo.com/video.mp4',
    'file' => 'file:///etc/passwd',
    'relative path' => '/admin/fotos',
    'empty' => '',
]);

test('thumbnailUrl derives a youtube thumbnail when no file was uploaded', function () {
    $video = new Video(['url' => 'https://www.youtube.com/watch?v=abc123XYZ']);

    expect($video->thumbnailUrl())->toBe('https://img.youtube.com/vi/abc123XYZ/hqdefault.jpg');
});

test('thumbnailUrl prefers the uploaded file over the youtube fallback', function () {
    $video = new Video(['url' => 'https://www.youtube.com/watch?v=abc123XYZ', 'thumbnail_path' => 'videos/capa.jpg']);

    expect($video->thumbnailUrl())->toContain('videos/capa.jpg');
});

test('thumbnailUrl returns null when there is no file and the url is not from youtube', function () {
    $video = new Video(['url' => 'https://vimeo.com/123456789']);

    expect($video->thumbnailUrl())->toBeNull();
});

test('platform identifies youtube, vimeo and other urls', function () {
    expect((new Video(['url' => 'https://www.youtube.com/watch?v=abc123']))->platform())->toBe('youtube')
        ->and((new Video(['url' => 'https://youtu.be/abc123']))->platform())->toBe('youtube')
        ->and((new Video(['url' => 'https://vimeo.com/123456789']))->platform())->toBe('vimeo')
        ->and((new Video(['url' => 'https://example.com/my-video']))->platform())->toBe('other');
});

test('externalUrl only exposes an http or https address for the "open the video" link', function () {
    expect((new Video(['url' => 'https://example.com/my-video']))->externalUrl())->toBe('https://example.com/my-video')
        ->and((new Video(['url' => 'javascript:alert(1)']))->externalUrl())->toBe('')
        ->and((new Video(['url' => 'ftp://servidor.exemplo.com/video.mp4']))->externalUrl())->toBe('');
});
