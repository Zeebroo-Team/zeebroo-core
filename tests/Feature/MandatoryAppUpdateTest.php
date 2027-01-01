<?php

use Illuminate\Routing\Middleware\SubstituteBindings;
use Modules\AppConnection\Models\AppRelease;

// The release check both desktop apps use: mandatory_version tells them when to stop an old app.
beforeEach(function () {
    foreach (glob(base_path('Modules/AppConnection/database/migrations/*_app_releases_table.php')) as $file) {
        (require $file)->up();
    }
});

function appRelease(string $version, array $extra = []): AppRelease
{
    return AppRelease::create($extra + [
        'app' => 'main', 'version' => $version, 'release_date' => '2027-01-01', 'channel' => 'stable',
        'is_latest' => false, 'notes' => [], 'windows_url' => 'https://example.com/app.exe',
    ]);
}

it('does not stop anyone when no release is mandatory', function () {
    appRelease('6.36.0', ['is_latest' => true]);

    $this->getJson('/api/releases/latest')->assertOk()
        ->assertJsonPath('data.version', '6.36.0')
        ->assertJsonPath('data.is_mandatory', false)
        ->assertJsonPath('data.mandatory_version', null);
});

it('returns an empty answer when nothing is published', function () {
    $this->getJson('/api/releases/latest')->assertOk()->assertJsonPath('data', null);
});

it('still reports a skipped mandatory release behind an optional latest one', function () {
    appRelease('6.9.0', ['is_mandatory' => true]);
    appRelease('6.36.0', ['is_mandatory' => true]);
    appRelease('6.37.0', ['is_latest' => true]);

    $this->getJson('/api/releases/latest')->assertOk()
        ->assertJsonPath('data.version', '6.37.0')
        ->assertJsonPath('data.mandatory_version', '6.36.0');
});

it('ignores mandatory releases of the other app, other channels and newer than latest', function () {
    appRelease('6.36.0', ['is_latest' => true]);
    appRelease('6.38.0', ['is_mandatory' => true]);
    appRelease('6.35.5', ['is_mandatory' => true, 'channel' => 'beta']);
    appRelease('2.9.0', ['is_mandatory' => true, 'is_latest' => true, 'app' => 'lite']);

    $this->getJson('/api/releases/latest')->assertJsonPath('data.mandatory_version', null);
    $this->getJson('/api/releases/latest?app=lite')->assertJsonPath('data.mandatory_version', '2.9.0');
});

it('saves and clears the tick from the admin page', function () {
    // Everything except route binding: this is about the form, not the admin login
    $middleware = array_diff(app('router')->gatherRouteMiddleware(app('router')->getRoutes()->getByName('admin.releases.update')), [SubstituteBindings::class]);
    $this->withoutMiddleware(array_map(fn ($m) => explode(':', $m)[0], $middleware));
    $form = ['app' => 'main', 'version' => '6.36.0', 'release_date' => '2027-01-01', 'channel' => 'stable', 'is_latest' => 1];

    $this->post('/admin/releases', $form + ['is_mandatory' => 1])->assertRedirect();
    $release = AppRelease::sole();
    expect($release->is_mandatory)->toBeTrue();

    $this->put("/admin/releases/{$release->id}", $form)->assertRedirect();
    expect($release->refresh()->is_mandatory)->toBeFalse();
});
