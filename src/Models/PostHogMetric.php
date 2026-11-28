<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostHogMetric extends Model
{
    protected $table = 'insights_posthog_metrics';

    protected $fillable = [
        'provider_instance_id',
        'metric_key',
        'dimension_type',
        'dimension_key',
        'metric_value',
        'unit',
        'period_start',
        'period_end',
        'granularity',
        'collected_at',
        'record_hash',
        'query_hash',
        'metadata',
    ];

    protected $casts = [
        'metric_value' => 'decimal:6',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'collected_at' => 'datetime',
    ];

    public function providerInstance(): BelongsTo
    {
        return $this->belongsTo(ProviderInstance::class, 'provider_instance_id');
    }
}
