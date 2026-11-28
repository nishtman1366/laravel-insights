<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClarityMetric extends Model
{
    protected $table = 'insights_clarity_metrics';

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
        'observation_window_days',
        'collected_at',
        'record_hash',
        'details',
    ];

    protected $casts = [
        'metric_value' => 'decimal:6',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'observation_window_days' => 'integer',
        'collected_at' => 'datetime',
    ];

    public function providerInstance(): BelongsTo
    {
        return $this->belongsTo(ProviderInstance::class, 'provider_instance_id');
    }
}
