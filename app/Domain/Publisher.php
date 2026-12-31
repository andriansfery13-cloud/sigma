<?php

namespace App\Domain;

use App\Models\Record;
use Illuminate\Support\Facades\DB;

class Publisher
{
    public static function run()
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }
        Record::where('kind', 'content')->where('status', 'scheduled')->where('due', '<=', now())->eachById(function ($target) {
            DB::transaction(function () use ($target) {
                $r = Record::scoped($target->organization_id, 'content')->lockForUpdate()->findOrFail($target->id);
                if ($r->status != 'scheduled' || $r->due->isFuture()) {
                    return;
                }
                $r->update(['status' => 'publishing']);
                Record::add($r->organization_id, 'post', $r->data + ['target' => $r->id], $r->account, 'published');
                $r->update(['status' => 'published']);
                Record::add($r->organization_id, 'audit', ['title' => 'Publikasi simulasi', 'ref' => $r->id]);
            });
        });
    }
}
