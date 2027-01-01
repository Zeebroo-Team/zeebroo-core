<?php

namespace Modules\AppConnection\Models;

use Illuminate\Database\Eloquent\Model;

class AppRelease extends Model
{
    public const APP_MAIN = 'main'; // electron_app — full Zeebroo POS desktop app
    public const APP_LITE = 'lite'; // electron_app_pos_lite — Zeebroo POS Lite

    public const APPS = [
        self::APP_MAIN => 'Zeebroo POS',
        self::APP_LITE => 'Zeebroo POS Lite',
    ];

    protected $fillable = [
        'app',
        'version',
        'release_date',
        'channel',
        'is_latest',
        'is_mandatory',
        'notes',
        'windows_url',
        'macos_url',       // Apple Silicon (arm64)
        'macos_intel_url', // Intel (x64)
        'linux_url',
    ];

    protected $casts = [
        'release_date' => 'date',
        'is_latest'    => 'boolean',
        'is_mandatory' => 'boolean',
        'notes'        => 'array',
    ];

    public static function latestStable(string $app = self::APP_MAIN): ?self
    {
        return static::where('app', $app)->where('channel', 'stable')->where('is_latest', true)->first()
            ?? static::where('app', $app)->where('channel', 'stable')->orderByDesc('release_date')->orderByDesc('id')->first();
    }

    /**
     * The newest mandatory version up to this release. An app older than it must update,
     * even when this release itself is optional (the user skipped a mandatory one).
     */
    public function mandatoryVersion(): ?string
    {
        return static::where('app', $this->app)->where('channel', $this->channel)->where('is_mandatory', true)
            ->pluck('version')
            ->filter(fn (string $version) => version_compare($version, $this->version, '<='))
            ->sort('version_compare')
            ->last();
    }
}
