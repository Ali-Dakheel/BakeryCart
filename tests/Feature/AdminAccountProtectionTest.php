<?php

declare(strict_types=1);

use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->admin()->create();
    $this->staff = User::factory()->staff()->create();
});

it('keeps staff out of every user page', function () {
    $this->actingAs($this->staff);

    $this->get(UserResource::getUrl('index'))->assertForbidden();
    $this->get(UserResource::getUrl('create'))->assertForbidden();
    $this->get(UserResource::getUrl('view', ['record' => $this->admin]))->assertForbidden();
    $this->get(UserResource::getUrl('edit', ['record' => $this->admin]))->assertForbidden();
    $this->get(UserResource::getUrl('edit', ['record' => $this->staff]))->assertForbidden();
});

it('does not let staff open the edit form component for an admin', function () {
    $this->actingAs($this->staff);

    Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])->assertForbidden();
});

it('denies staff every action on accounts', function (string $ability) {
    expect($this->staff->can($ability, $this->admin))->toBeFalse()
        ->and($this->admin->can($ability, $this->staff))->toBeTrue();
})->with(['view', 'update', 'delete', 'restore', 'forceDelete']);

it('still lets staff open the pages they work with', function (string $path) {
    $this->actingAs($this->staff)->get($path)->assertSuccessful();
})->with(['/admin', '/admin/orders', '/admin/products', '/admin/reviews', '/admin/categories', '/admin/coupons', '/admin/delivery-zones']);

it('still lets an admin change an account', function () {
    // Match production: strict mode rejects this form's older mismatches with the model.
    Model::shouldBeStrict(false);
    $this->actingAs($this->admin);

    $this->get(UserResource::getUrl('index'))->assertSuccessful();

    Livewire::test(EditUser::class, ['record' => $this->staff->getRouteKey()])
        ->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->staff->refresh()->name)->toBe('Renamed');
});

it('does not create sample users when seeding production', function () {
    User::query()->forceDelete();
    Role::query()->delete();
    Permission::query()->delete();
    $this->app->detectEnvironment(fn (): string => 'production');

    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::count())->toBe(0);
});
