<?php

namespace Database\Seeders;

use App\Models\Record;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $all = explode(' ', 'accounts.connect posts.create posts.review posts.publish comments.read comments.classify comments.reply complaints.assign complaints.resolve analytics.read reports.export settings.manage audit.read');
        foreach ($all as $p) {
            Permission::findOrCreate($p);
        }
        $roles = ['org_admin' => $all, 'manager' => array_diff($all, ['settings.manage']), 'viewer' => ['analytics.read'], 'editor' => ['posts.create', 'analytics.read'], 'reviewer' => ['posts.review', 'posts.publish', 'analytics.read'], 'analyst' => ['analytics.read', 'reports.export'], 'moderator' => ['comments.read', 'comments.classify', 'comments.reply', 'complaints.assign'], 'opd_officer' => ['complaints.resolve'], 'platform_admin' => []];
        foreach (['Diskominfo', 'Humas'] as $idx => $name) {
            if (DB::table('organizations')->where('name', $name)->exists()) {
                continue;
            }
            $org = DB::table('organizations')->insertGetId(['name' => $name]);
            setPermissionsTeamId($org);
            foreach ($roles as $role => $perms) {
                Role::findOrCreate($role)->syncPermissions(array_values($perms));
            }
            foreach (['org_admin', 'viewer', 'editor', 'reviewer', 'opd_officer'] as $role) {
                if ($idx && $role != 'org_admin') {
                    continue;
                }
                $u = User::firstOrCreate(['email' => $role.'@sigma.test'], ['name' => ucwords(str_replace('_', ' ', $role)), 'password' => app()->isLocal() ? trim(file_get_contents(storage_path('demo-password.txt'))) : 'testing-only']);
                $u->forceFill(['email_verified_at' => now()])->save();
                DB::table('memberships')->insert(['organization_id' => $org, 'user_id' => $u->id]);
                $u->assignRole($role);
            }
            foreach (explode('|', 'Bantuan|Bencana|Infrastruktur|Pelayanan publik|Kritik/saran|Apresiasi|Pertanyaan|Politik|SARA/ujaran kebencian|Bullying|Ancaman|Dugaan hoaks|Spam|Lainnya') as $title) {
                Record::add($org, 'category', ['title' => $title, 'version' => 1]);
            }
            if ($idx) {
                continue;
            }
            foreach (['Instagram', 'TikTok'] as $k => $a) {
                Record::add($org, 'account', ['title' => $a, 'username' => '@demo_'.strtolower($name)], $a);
                for ($i = 30; $i >= 0; $i--) {
                    $v = ($k + 1) * [1210, 1540, 1320, 1980, 1820, 2170, 1640, 2690, 2260, 2430, 3110][$i % 11];
                    $r = Record::add($org, 'metric', ['views' => $v, 'followers' => 12500 - 20 * $i, 'reach' => intval($v * .67), 'likes' => intval($v * .05), 'shares' => 27, 'saves' => 13, 'comments' => 16], $a);
                    $r->created_at = now()->subDays($i);
                    $r->save();
                }
                foreach (['Jadwal layanan keliling', 'Ruang terbuka hijau', 'Panduan layanan digital'] as $i => $title) {
                    Record::add($org, 'post', ['title' => $title, 'views' => [8430, 6290, 3810][$i], 'caption' => 'Informasi layanan masyarakat.'], $a, 'published');
                }
            }
            foreach (['Lampu jalan di dekat taman mati, mohon diperbaiki.', 'Hatur nuhun kanggo inpormasina!', 'Kapan pendaftaran dibuka?', 'The service was helpful.'] as $i => $title) {
                Record::add($org, 'comment', compact('title') + ['category' => ['Infrastruktur', 'Apresiasi', 'Pertanyaan', 'Apresiasi'][$i], 'sentiment' => ['Negatif', 'Positif', 'Netral', 'Positif'][$i], 'post' => 'Panduan layanan digital'], $i % 2 ? 'TikTok' : 'Instagram', 'baru');
            }
        }
    }
}
