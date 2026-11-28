<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MetricRecord extends Model
{
    protected $table = 'insights_metric_records';

    protected $fillable = [
        'website_id',
        'provider_instance_id',
        'page_id',
        'metric_key',
        'dimension_type',
        'dimension_key',
        'dimension_label',
        'scope_key',
        'metric_value',
        'unit',
        'period_start',
        'period_end',
        'granularity',
        'observation_window_days',
        'collected_at',
        'record_hash',
    ];

    protected $casts = [
        'metric_value' => 'decimal:6',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'observation_window_days' => 'integer',
        'collected_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }

    public function providerInstance(): BelongsTo
    {
        return $this->belongsTo(ProviderInstance::class, 'provider_instance_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'page_id');
    }
}
