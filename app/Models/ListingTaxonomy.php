<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ListingTaxonomy extends Model
{
    protected $table = 'listing_taxonomies';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_primary'=>'boolean'];
    }

    public $timestamps = false;
}
