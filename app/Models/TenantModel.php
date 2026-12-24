<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Every row of an organisation. Without an organisation nothing is read or written; a row cannot move to another one. */
abstract class TenantModel extends Model
{
    protected $guarded = ['id', 'org_id'];

    protected $hidden = ['org_id'];

    protected static function booted(): void
    {
        static::addGlobalScope('org', fn (Builder $query) => $query->where($query->getModel()->qualifyColumn('org_id'), Tenant::id()));
        static::creating(function (self $row) {
            $row->setAttribute('org_id', Tenant::id());
        });
        static::saving(function (self $row) {
            if ($row->exists && ($row->isDirty('org_id') || (int) $row->getOriginal('org_id') !== Tenant::id())) {
                throw new LogicException('A row of another organisation.');
            }
        });
    }
}
