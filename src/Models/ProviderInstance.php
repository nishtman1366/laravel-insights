<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderInstance extends Model
{
    protected $table = 'insights_provider_instances';

    protected $fillable = [
        'website_id',
        'provider',
        'identifier',
        'external_identifier',
        'host',
        'enabled',
        'last_successful_sync_at',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'last_successful_sync_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }

    public function metricRecords(): HasMany
    {
        return $this->hasMany(MetricRecord::class, 'provider_instance_id');
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class, 'provider_instance_id');
    }

    public function clarityMetrics(): HasMany
    {
        return $this->hasMany(ClarityMetric::class, 'provider_instance_id');
    }

    public function posthogMetrics(): HasMany
    {
        return $this->hasMany(PostHogMetric::class, 'provider_instance_id');
    }
}
