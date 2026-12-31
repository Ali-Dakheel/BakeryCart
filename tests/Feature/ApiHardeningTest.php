<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('caps page sizes', function (string $query, int $expected) {
    $this->getJson("/api/v1/products?{$query}")->assertOk()->assertJsonPath('meta.per_page', $expected);
})->with([
    ['', 15],
    ['per_page=24', 24],
    ['per_page=999999', 100],
    ['per_page=-1', 1],
    ['per_page[]=5', 1],
]);

it('caps list limits', function () {
    Product::factory()->count(55)->create(['is_available' => true]);

    $this->getJson('/api/v1/products/popular?limit=100000')->assertOk()->assertJsonCount(50, 'data');
    $this->getJson('/api/v1/products/popular?limit=6')->assertOk()->assertJsonCount(6, 'data');
});

it('follows the review approval setting', function (?string $setting, bool $approved) {
    if ($setting !== null) {
        Setting::create(['key' => 'reviews_require_approval', 'value' => $setting, 'type' => 'boolean', 'group' => 'system']);
    }

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/products/'.Product::factory()->create()->id.'/reviews', ['rating' => 5, 'comment' => 'Good'])
        ->assertCreated();

    expect(Review::sole()->is_approved)->toBe($approved);
})->with([['true', false], ['false', true], [null, false]]);

it('only believes forwarded addresses that come from a trusted proxy', function (string $peer, string $forwarded, string $expected) {
    Route::get('/_ip', fn () => request()->ip().' '.request()->getHost());

    $this->withServerVariables(['REMOTE_ADDR' => $peer, 'HTTP_X_FORWARDED_FOR' => $forwarded, 'HTTP_X_FORWARDED_HOST' => 'evil.example'])
        ->get('http://shop.example/_ip')
        ->assertContent("{$expected} shop.example");
})->with([
    'direct visitor cannot fake it' => ['8.8.8.8', '1.2.3.4', '8.8.8.8'],
    'reverse proxy' => ['10.0.1.5', '1.2.3.4', '1.2.3.4'],
    'faked entry before the real one' => ['10.0.1.5', '9.9.9.9, 1.2.3.4', '1.2.3.4'],
    'through Cloudflare' => ['10.0.1.5', '9.9.9.9, 1.2.3.4, 172.68.1.1', '1.2.3.4'],
]);

it('still builds https links behind the proxy', function () {
    Route::get('/_url', fn () => url('/x'));

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_PORT' => '443'])
        ->get('http://shop.example/_url')
        ->assertContent('https://shop.example/x');
});
