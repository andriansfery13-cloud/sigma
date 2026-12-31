<?php

namespace App\Domain;

class Insights
{
    public static function rate($n, $d)
    {
        return $n !== null && $d > 0 ? round(100 * $n / $d, 2) : null;
    }

    public static function score(array $features, array $history)
    {
        $weight = 0;
        $sum = 0;
        $factors = [];
        foreach (['velocity' => 30, 'share' => 25, 'retention' => 20, 'engagement' => 15, 'save' => 10] as $key => $w) {
            $v = $features[$key] ?? null;
            $sample = array_filter(array_column($history, $key), 'is_numeric');
            if (! is_numeric($v) || count($sample) < 20) {
                continue;
            }
            $rank = 100 * array_sum(array_map(fn ($n) => $n < $v ? 1 : ($n == $v ? .5 : 0), $sample)) / count($sample);
            $factors[$key] = $rank;
            $sum += $rank * $w;
            $weight += $w;
        }

        return ['coverage' => $weight, 'score' => $weight >= 60 ? round($sum / $weight, 1) : null, 'factors' => $factors];
    }

    public static function summary($rows)
    {
        $last = $rows->last()?->data;
        $total = fn ($k) => $rows->isEmpty() || $rows->contains(fn ($r) => ! isset($r->data[$k])) ? null : $rows->sum("data.$k");
        $views = $total('views');
        $parts = array_map($total, ['likes', 'comments', 'shares', 'saves']);

        return ['Tayangan' => $views, 'Jangkauan harian terakhir' => $last['reach'] ?? null, 'Interaksi / tayangan' => self::rate(in_array(null, $parts, true) ? null : array_sum($parts), $views), 'Pengikut terakhir' => $last['followers'] ?? null, 'Komentar' => $total('comments')];
    }
}
