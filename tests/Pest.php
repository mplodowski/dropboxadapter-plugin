<?php

use Illuminate\Encryption\Encrypter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Crypt;
use Renatio\DropboxAdapter\Models\Settings;
use Renatio\DropboxAdapter\Tests\TestCase;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\TokenProvider;
use Spatie\FlysystemDropbox\DropboxAdapter;

pest()->extend(TestCase::class)
    ->beforeEach(fn () => $this->setUpOctoberPlugin())
    ->afterEach(fn () => $this->tearDownOctoberPlugin())
    ->in(__DIR__);

/**
 * Extracts the token provider from the Dropbox client behind a disk, so tests can
 * assert which credentials the provider actually handed to the SDK.
 */
function dropboxTokenProvider(FilesystemAdapter $disk): TokenProvider
{
    return (new ReflectionProperty(Client::class, 'tokenProvider'))->getValue(dropboxClient($disk));
}

/**
 * Renders the Guzzle handler stack behind a disk, so tests can assert which
 * middleware the Dropbox client was given.
 */
function dropboxHandlerStack(FilesystemAdapter $disk): string
{
    $httpClient = (new ReflectionProperty(Client::class, 'client'))->getValue(dropboxClient($disk));

    return (string) $httpClient->getConfig('handler');
}

function dropboxClient(FilesystemAdapter $disk): Client
{
    return (new ReflectionProperty(DropboxAdapter::class, 'client'))->getValue($disk->getAdapter());
}

/**
 * Replaces the HTTP client behind a disk with mocked responses, so Dropbox API calls
 * can be exercised without network access.
 *
 * @param  array<int, GuzzleHttp\Psr7\Response|Throwable>  $responses
 * @return ArrayObject<int, array<string, mixed>>
 */
function mockDropboxHttp(FilesystemAdapter $disk, array $responses): ArrayObject
{
    $history = new ArrayObject;
    $stack = GuzzleHttp\HandlerStack::create(new GuzzleHttp\Handler\MockHandler($responses));
    $stack->push(GuzzleHttp\Middleware::history($history));

    $property = new ReflectionProperty(Client::class, 'client');
    $property->setValue(dropboxClient($disk), new GuzzleHttp\Client(['handler' => $stack]));

    /** @var ArrayObject<int, array<string, mixed>> $history */
    return $history;
}

/**
 * Swaps the encrypter for one with a fresh key and forgets the cached settings, as
 * after moving a site to a server with a different APP_KEY.
 */
function useAnotherAppKey(): void
{
    $cipher = config('app.cipher');

    app()->instance('encrypter', new Encrypter(Encrypter::generateKey($cipher), $cipher));
    Crypt::clearResolvedInstance('encrypter');
    Settings::clearInternalCache();
}

/**
 * Calls a handler of the settings page the way a posted form does.
 *
 * @param  array<string, mixed>  $input
 * @param  array<string, string>  $post
 */
function callSettingsHandler(string $handler, array $input, array $post = []): mixed
{
    request()->setMethod('POST');
    request()->request->replace(['Settings' => $input] + $post);

    Settings::clearInternalCache();
    $model = Settings::instance();
    $controller = new Backend\Classes\Controller;

    (new Backend\Widgets\Form($controller, [
        'model' => $model,
        'arrayName' => 'Settings',
        'fields' => $model->getFieldConfig()->fields,
    ]))->bindToController();

    return $controller->{$handler}();
}
