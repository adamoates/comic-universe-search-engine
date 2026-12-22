<?php

use App\Exceptions\UpstreamApiException;
use App\Services\ComicVineService;
use App\Services\MarvelService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

it('redacts the query string of a transport failure and drops the original exception', function () {
    $e = UpstreamApiException::fromTransportFailure(
        'Failed to fetch from Comic Vine',
        new ConnectionException('cURL error 28: timed out for https://comicvine.gamespot.com/api/search/?api_key=SECRET123&query=bat'),
    );

    expect($e->getMessage())->toBe('Failed to fetch from Comic Vine')
        ->and($e->getPrevious()->getMessage())->not->toContain('SECRET123')
        ->and($e->getPrevious()->getMessage())->toContain('?[redacted]')
        ->and($e->getPrevious()->getPrevious())->toBeNull();
});

it('never carries upstream keys out of the services on timeouts', function (Closure $call, string $secret) {
    config([
        'comic_vine.api_key' => 'cv-SECRET',
        'services.marvel.public_key' => 'pub-SECRET',
        'services.marvel.private_key' => 'priv-SECRET',
    ]);
    Http::fake(fn ($request) => throw new ConnectionException('timed out for '.$request->url()));

    try {
        $call();
        $this->fail('expected an UpstreamApiException');
    } catch (UpstreamApiException $e) {
        $chain = '';
        for ($x = $e; $x; $x = $x->getPrevious()) {
            $chain .= $x->getMessage();
        }
        expect($chain)->not->toContain($secret);
    }
})->with([
    'comic vine' => [fn () => app(ComicVineService::class)->search('bat', 'character', 1), 'cv-SECRET'],
    'marvel' => [fn () => app(MarvelService::class)->search('spider', 'character', 1), 'pub-SECRET'],
]);
