<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Page extends Model
{
    protected $table = 'insights_pages';

    protected $fillable = [
        'website_id',
        'canonical_url',
        'url_hash',
        'title',
        'normalized_at',
    ];

    protected $casts = [
        'normalized_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'website_id');
    }

    public function metricRecords(): HasMany
    {
        return $this->hasMany(MetricRecord::class, 'page_id');
    }
}
