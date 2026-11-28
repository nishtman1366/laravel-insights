<?php

namespace Nishtman\LaravelInsights\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends Model
{
    protected $table = 'insights_websites';

    protected $fillable = [
        'key',
        'name',
        'url',
        'timezone',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    public function providerInstances(): HasMany
    {
        return $this->hasMany(ProviderInstance::class, 'website_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'website_id');
    }

    public function metricRecords(): HasMany
    {
        return $this->hasMany(MetricRecord::class, 'website_id');
    }
}
