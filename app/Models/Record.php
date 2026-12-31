<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Record extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $casts = ['data' => 'array', 'due' => 'datetime'];

    public static function scoped(int $org, string $kind)
    {
        return self::where(['organization_id' => $org, 'kind' => $kind]);
    }

    public static function add(int $org, string $kind, array $data, $account = null, $status = 'aktif', $due = null)
    {
        return self::create(['organization_id' => $org] + compact('kind', 'data', 'account', 'status', 'due'));
    }
}
