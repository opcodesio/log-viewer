<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    config(['log-viewer.hosts' => [
        'remote' => [
            'host' => 'https://example.com/log-viewer-remote',
            'auth' => ['token' => 'secret-token'],
        ],
    ]]);
});

it('returns a local download url when requesting a download from a remote host', function ($routeName, $routeParams, $remotePath) {
    Http::fake(['*' => Http::response(['url' => 'https://example.com/log-viewer-remote/api/signed'])]);

    $response = $this->getJson(route($routeName, $routeParams + ['host' => 'remote']))->assertOk();

    Http::assertSent(fn (Request $request) => $request->url() === "https://example.com/log-viewer-remote{$remotePath}/request"
        && $request->hasHeader('Authorization', 'Bearer secret-token'));

    $url = $response->json('url');
    expect($url)->toStartWith(route('log-viewer.hosts.download', 'remote'))
        ->and(URL::hasValidSignature(Illuminate\Http\Request::create($url)))->toBeTrue();

    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    expect($query['path'])->toBe($remotePath);
})->with([
    'file' => ['log-viewer.files.request-download', ['fileIdentifier' => 'abc'], '/api/files/abc/download'],
    'folder' => ['log-viewer.folders.request-download', ['folderIdentifier' => 'abc'], '/api/folders/abc/download'],
]);

it('passes through remote errors when requesting a download', function () {
    Http::fake(['*' => Http::response(['message' => 'Forbidden'], 403)]);

    $this->getJson(route('log-viewer.files.request-download', ['fileIdentifier' => 'abc', 'host' => 'remote']))
        ->assertForbidden()
        ->assertJson(['message' => 'Forbidden']);
});

it('streams a file downloaded from a remote host using its auth', function () {
    Http::fake([
        'example.com/log-viewer-remote/api/files/abc/download/request' => Http::response(['url' => 'https://example.com/log-viewer-remote/api/files/abc/download?signature=xyz']),
        'example.com/log-viewer-remote/api/files/abc/download?signature=xyz' => Http::response('log contents', 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename=laravel.log',
        ]),
    ]);

    $url = URL::temporarySignedRoute('log-viewer.hosts.download', now()->addMinute(), [
        'hostIdentifier' => 'remote',
        'path' => '/api/files/abc/download',
    ]);

    $response = $this->get($url)->assertOk();

    expect($response->streamedContent())->toBe('log contents')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=laravel.log');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer secret-token'));
});

it('rejects unsigned remote download urls', function () {
    Http::fake();

    $this->get(route('log-viewer.hosts.download', ['hostIdentifier' => 'remote', 'path' => '/api/files/abc/download']))
        ->assertForbidden();

    Http::assertNothingSent();
});
