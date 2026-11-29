<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncRun extends Model
{
    protected $table = 'insights_sync_runs';

    protected $fillable = [
        'provider_instance_id',
        'status',
        'request_signature',
        'request_num_of_days',
        'request_dimensions',
        'requested_start',
        'requested_end',
        'collected_start',
        'collected_end',
        'started_at',
        'completed_at',
        'api_requests',
        'records_processed',
        'records_created',
        'records_updated',
        'retry_count',
        'error_code',
        'error_message',
    ];

    protected $casts = [
        'requested_start' => 'datetime',
        'requested_end' => 'datetime',
        'collected_start' => 'datetime',
        'collected_end' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'api_requests' => 'integer',
        'records_processed' => 'integer',
        'records_created' => 'integer',
        'records_updated' => 'integer',
        'retry_count' => 'integer',
        'request_num_of_days' => 'integer',
    ];

    public function providerInstance(): BelongsTo
    {
        return $this->belongsTo(ProviderInstance::class, 'provider_instance_id');
    }
}
