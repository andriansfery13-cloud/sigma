<?php

namespace App\Domain;

use App\Models\Record;

class Warning
{
    public static function run()
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }
        foreach (Record::where('kind', 'account')->cursor() as $a) {
            $org = $a->organization_id;
            $account = $a->account;
            $now = now();
            $base = Record::scoped($org, 'comment')->where('account', $account);
            $recent = (clone $base)->where('created_at', '>=', $now->copy()->subHour())->get()->groupBy('data.category');
            foreach ($recent as $category => $rows) {
                $count = $rows->unique('data.title')->count();
                $limit = $a->data['threshold'] ?? 10;
                if ($count < $limit) {
                    continue;
                }
                $history = collect(range(1, 7))->map(function ($i) use ($base, $now, $category) {
                    $end = $now->copy()->subDays($i);

                    return (clone $base)->where('data->category', $category)->whereBetween('created_at', [$end->copy()->subHour(), $end])->get()->unique('data.title')->count();
                });
                $median = $history->median();
                if ($count < 3 * $median || Record::scoped($org, 'alert')->where('account', $account)->where('data->category', $category)->where('created_at', '>=', $now->copy()->subHour())->exists()) {
                    continue;
                }
                Record::add($org, 'alert', ['title' => "$category · $count komentar unik dalam 60 menit, median 7 hari $median", 'category' => $category, 'count' => $count, 'median' => $median], $account, 'baru');
            }
        }
    }
}
