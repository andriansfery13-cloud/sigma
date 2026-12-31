<?php

namespace App\Http\Controllers;

use App\Domain\Insights;
use App\Domain\Report;
use App\Models\Record;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class Workspace extends Controller
{
    private $org;

    private $user;

    private $orgs;

    private function init(Request $r)
    {
        abort_unless(app()->environment('local', 'testing') && $r->user()->email_verified_at, 403);
        $this->user = $r->user();
        $this->orgs = DB::table('organizations')->whereIn('id', DB::table('memberships')->select('organization_id')->where('user_id', $this->user->id))->get();
        $this->org = $r->session()->get('org', $this->orgs->first()?->id);
        abort_unless($this->org && $this->orgs->contains('id', $this->org), 403);
        setPermissionsTeamId($this->org);
        $this->user->unsetRelation('roles')->unsetRelation('permissions');
    }

    private function check($permission)
    {
        abort_unless($this->user->can($permission), 403);
    }

    private function q($kind)
    {
        return Record::scoped($this->org, $kind);
    }

    private function add($kind, $data, $a = null, $status = 'aktif', $due = null)
    {
        return Record::add($this->org, $kind, $data, $a, $status, $due);
    }

    private function members()
    {
        return DB::table('users')->join('memberships', 'users.id', '=', 'memberships.user_id')->where('organization_id', $this->org)->get(['users.id', 'users.name']);
    }

    public function change(Request $r)
    {
        $this->init($r);
        $id = $r->integer('org');
        abort_unless($this->orgs->contains('id', $id), 403);
        session(['org' => $id]);

        return redirect('/dashboard');
    }

    public function file(Request $r, $id)
    {
        $this->init($r);
        $this->check('posts.create');
        $m = $this->q('media')->findOrFail($id);

        return Storage::disk('local')->response($m->data['path'], null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private,no-store']);
    }

    public function show(Request $r, $page)
    {
        $this->init($r);
        $ability = ['contents' => 'posts.create', 'media' => 'posts.create', 'inbox' => 'comments.read', 'categories' => 'comments.classify', 'reports' => 'reports.export', 'export' => 'reports.export', 'settings' => 'settings.manage', 'audit' => 'audit.read'];
        if ($page == 'complaints') {
            abort_unless($this->user->canAny(['complaints.assign', 'complaints.resolve']), 403);
        } elseif ($page == 'calendar') {
            abort_unless($this->user->canAny(['posts.create', 'posts.review', 'posts.publish']), 403);
        } elseif ($page != 'dashboard') {
            $this->check($ability[$page] ?? 'analytics.read');
        }
        $r->validate(['account' => 'nullable|string|max:40', 'days' => 'nullable|in:7,14,30', 'q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:40', 'category' => 'nullable|string|max:80', 'sentiment' => 'nullable|string|max:20']);
        $accounts = $this->q('account')->get();
        $account = $r->account ?? $accounts->first()?->account;
        abort_if($account && ! $accounts->contains('account', $account), 404);
        $days = (int) ($r->days ?? 14);
        $since = now('Asia/Jakarta')->startOfDay()->subDays($days - 1)->utc();
        $byAccount = fn ($kind) => $this->q($kind)->where('account', $account);
        $metrics = $this->user->can('analytics.read') ? $byAccount('metric')->where('created_at', '>=', $since)->oldest()->get() : collect();
        $stats = Insights::summary($metrics);
        $tickets = $byAccount('ticket');
        if (! $this->user->can('complaints.assign')) {
            $tickets->where('data->assigned', $this->user->id);
        }
        $stats['Tiket terbuka'] = $this->user->canAny(['complaints.assign', 'complaints.resolve']) ? (clone $tickets)->whereNotIn('status', ['closed', 'rejected', 'duplicate'])->count() : null;
        if ($page == 'export') {
            $this->add('audit', ['title' => 'Ekspor CSV', 'actor' => $this->user->name], $account);
            $r->validate(['format' => 'nullable|in:csv,xlsx,docx,pdf']);

            return Report::download($r->input('format', 'csv'), $stats, $account, $days, $this->orgs->firstWhere('id', $this->org)->name, $metrics->last()?->created_at);
        }
        $kind = ['contents' => 'content', 'calendar' => 'content', 'inbox' => 'comment', 'media' => 'media', 'categories' => 'category', 'complaints' => 'ticket', 'audit' => 'audit', 'alerts' => 'alert', 'trends' => 'trend', 'settings' => 'account'][$page] ?? 'post';
        $query = $kind == 'ticket' ? $tickets : (in_array($kind, ['category', 'media', 'audit', 'account']) ? $this->q($kind) : $byAccount($kind));
        if ($kind == 'post' && ! $this->user->can('analytics.read')) {
            $query->whereRaw('1=0');
        }
        if (in_array($kind, ['post', 'comment', 'trend'])) {
            $query->where('created_at', '>=', $since);
        }
        if ($r->q) {
            $query->where('data->title', 'like', '%'.$r->q.'%');
        }
        if ($r->status) {
            $query->where('status', $r->status);
        }
        foreach (['sentiment', 'category'] as $key) {
            if ($r->$key) {
                $query->where("data->$key", $r->$key);
            }
        }
        $rows = $query->latest()->orderByDesc('id')->paginate(20)->withQueryString();
        $media = $this->user->can('posts.create') ? $this->q('media')->latest()->limit(100)->get() : collect();
        foreach ($media as $m) {
            $m->url = URL::temporarySignedRoute('asset.private', now()->addMinutes(30), ['id' => $m->id]);
        }
        $events = $page == 'calendar' ? $byAccount('content')->whereNotNull('due')->get(['due', 'data', 'status']) : [];
        $versions = in_array($page, ['calendar', 'contents']) ? $this->q('version')->whereIn('data->parent', $rows->pluck('id'))->latest()->get() : [];
        $categories = $this->q('category')->where('status', 'aktif')->get();
        $members = in_array($page, ['inbox', 'complaints', 'settings']) ? $this->members() : [];
        $permissions = $this->user->getAllPermissions()->pluck('name');
        $org = $this->org;
        $orgs = $this->orgs;
        $name = $this->user->name;
        $issues = $this->user->can('analytics.read') ? $byAccount('comment')->where('created_at', '>=', $since)->get()->countBy('data.category') : [];

        return inertia('App', compact('events', 'versions', 'name', 'org', 'orgs', 'permissions', 'page', 'rows', 'metrics', 'stats', 'members', 'categories', 'media', 'account', 'accounts', 'days', 'issues') + ['filters' => $r->only('q', 'status', 'category', 'sentiment')]);
    }

    public function act(Request $r, string $action)
    {
        $this->init($r);
        $rules = ['threshold' => 'settings.manage', 'connect' => 'accounts.connect', 'save' => 'posts.create', 'upload' => 'posts.create', 'submit' => 'posts.create', 'approve' => 'posts.review', 'reject' => 'posts.review', 'schedule' => 'posts.publish', 'cancel' => 'posts.publish', 'category' => 'comments.classify', 'remove' => 'comments.classify', 'label' => 'comments.classify', 'reply' => 'comments.reply', 'ticket' => 'complaints.assign', 'transition' => 'complaints.resolve', 'ack' => 'analytics.read', 'resolve' => 'analytics.read'];
        abort_unless(isset($rules[$action]), 404);
        if ($action == 'transition') {
            abort_unless($this->user->canAny(['complaints.resolve', 'complaints.assign']), 403);
        } else {
            $this->check($rules[$action]);
        }
        $r->validate(['id' => 'nullable|ulid', 'account' => 'required|in:Instagram,TikTok', 'title' => 'nullable|string|max:160', 'caption' => 'nullable|string|max:4000', 'note' => 'nullable|string|max:1000', 'media' => 'nullable|ulid', 'assigned' => 'nullable|integer', 'category' => 'nullable|string|max:100', 'department' => 'nullable|string|max:100']);
        $a = $r->account;
        $uid = $this->user->id;
        DB::transaction(function () use ($r, $action, $a, $uid) {
            DB::table('organizations')->where('id', $this->org)->lockForUpdate()->first();
            $account = $this->q('account')->where('account', $a)->first();
            $get = function ($kind) use ($r, $a) {
                $m = $this->q($kind)->lockForUpdate()->findOrFail($r->id);
                abort_if($m->account && $m->account !== $a, 404);

                return $m;
            };
            $fail = fn ($msg) => throw ValidationException::withMessages(['form' => $msg]);
            if ($action == 'connect') {
                if ($account) {
                    $fail('Akun demo sudah terhubung.');
                }
                $this->add('account', ['title' => $a, 'username' => '@demo_'.$this->org], $a);
            } elseif (! $account) {
                $fail('Hubungkan akun demo terlebih dahulu.');
            } elseif ($action == 'threshold') {
                $r->validate(['threshold' => 'required|integer|min:1|max:10000']);
                $account->update(['data' => array_merge($account->data, ['threshold' => $r->integer('threshold')])]);
            } elseif ($action == 'upload') {
                $r->validate(['file' => 'required|file|mimes:jpeg,png,webp,mp4|max:20480', 'rights' => 'accepted']);
                $f = $r->file('file');
                $path = $f->store("org/$this->org", 'local');
                abort_unless($path, 500);
                $this->add('media', ['title' => $f->getClientOriginalName(), 'path' => $path, 'size' => $f->getSize(), 'mime' => $f->getMimeType(), 'tag' => $r->note, 'owner' => $uid]);
            } elseif ($action == 'save') {
                $r->validate(['title' => 'required', 'caption' => 'required']);
                if ($r->media) {
                    $this->q('media')->findOrFail($r->media);
                }
                $m = $r->id ? $get('content') : $this->add('content', [], $a, 'draft');
                abort_unless(in_array($m->status, ['draft', 'approved']), 409);
                $v = ['title' => $r->title, 'caption' => $r->caption, 'media' => $r->media, 'author' => $uid, 'version' => ($m->data['version'] ?? 0) + 1];
                $this->add('version', $v + ['parent' => $m->id], $a);
                $m->update(['data' => $v, 'status' => 'draft']);
            } elseif (in_array($action, ['submit', 'approve', 'reject', 'schedule', 'cancel'])) {
                $m = $get('content');
                [$from,$to] = ['submit' => ['draft', 'in_review'], 'approve' => ['in_review', 'approved'], 'reject' => ['in_review', 'draft'], 'schedule' => ['approved', 'scheduled'], 'cancel' => ['scheduled', 'approved']][$action];
                abort_unless($m->status == $from, 409);
                $due = null;
                $data = $m->data;
                if ($action == 'approve') {
                    $data['reviewer'] = $uid;
                }
                if ($action == 'schedule') {
                    $r->validate(['due' => 'required|date_format:Y-m-d\\TH:i']);
                    $due = CarbonImmutable::parse($r->due, 'Asia/Jakarta')->utc();
                    if ($due->isPast()) {
                        $fail('Pilih waktu mendatang dalam WIB.');
                    }
                }
                $m->update(['status' => $to, 'due' => $due, 'data' => $data]);
            } elseif ($action == 'category') {
                $r->validate(['title' => 'required', 'priority' => 'required|integer|min:1|max:100', 'active' => 'required|boolean']);
                $m = $r->id ? $get('category') : $this->add('category', []);
                if ($this->q('category')->where('id', '!=', $m->id)->where('data->title', $r->title)->exists()) {
                    $fail('Kategori sudah ada.');
                }
                $m->update(['data' => $r->only('title', 'note', 'priority') + ['version' => ($m->data['version'] ?? 0) + 1], 'status' => $r->active ? 'aktif' : 'nonaktif']);
            } elseif ($action == 'remove') {
                $get('category')->delete();
            } elseif (in_array($action, ['label', 'reply', 'ticket'])) {
                $m = $get('comment');
                $d = $m->data;
                if ($action == 'label') {
                    $r->validate(['sentiment' => 'required|in:Positif,Negatif,Netral,Campuran,Tidak diketahui']);
                    $this->q('category')->where('status', 'aktif')->where('data->title', $r->category)->firstOrFail();
                    if ($r->assigned) {
                        abort_unless($this->members()->contains('id', $r->assigned), 422);
                    }
                    $d = array_merge($d, $r->only('category', 'sentiment', 'assigned'));
                } elseif ($action == 'reply') {
                    $r->validate(['note' => 'required']);
                    $d['reply'] = $r->note;
                } else {
                    if (isset($d['ticket'])) {
                        $fail('Tiket sudah dibuat.');
                    }
                    $r->validate(['priority' => 'required|in:normal,tinggi,kritis']);
                    $t = $this->add('ticket', ['title' => $d['title'], 'source' => $m->id, 'category' => $d['category'], 'priority' => $r->priority, 'timeline' => []], $a, 'new', now()->addHours(['normal' => 72, 'tinggi' => 24, 'kritis' => 4][$r->priority]));
                    $d['ticket'] = $t->id;
                }
                $m->update(['data' => $d, 'status' => 'ditinjau']);
            } elseif ($action == 'transition') {
                $m = $get('ticket');
                $d = $m->data;
                $next = $r->next;
                if (! $this->user->can('complaints.assign')) {
                    abort_unless(($d['assigned'] ?? null) === $uid && in_array($next, ['in_progress', 'resolved']), 403);
                }
                $flow = ['new' => ['verified', 'rejected', 'duplicate'], 'verified' => ['assigned'], 'assigned' => ['in_progress'], 'in_progress' => ['resolved'], 'resolved' => ['closed', 'in_progress'], 'closed' => ['in_progress'], 'duplicate' => ['new'], 'rejected' => ['new']];
                abort_unless(in_array($next, $flow[$m->status], true), 409);
                if (in_array($next, ['rejected', 'duplicate', 'resolved']) || $m->status == 'closed') {
                    $r->validate(['note' => 'required']);
                }
                if ($next == 'assigned') {
                    $r->validate(['department' => 'required', 'assigned' => 'required']);
                    if (! $this->members()->contains('id', $r->assigned)) {
                        $fail('Petugas tidak tersedia.');
                    }
                    $d['department'] = $r->department;
                    $d['assigned'] = $r->integer('assigned');
                }
                $d['timeline'][] = ['status' => $next, 'note' => $r->note, 'actor' => $this->user->name, 'at' => now()];
                $m->update(['status' => $next, 'data' => $d]);
            } else {
                $this->check('settings.manage');
                $m = $get('alert');
                $m->update(['status' => $action == 'ack' ? 'ditinjau' : 'selesai']);
            }
            $this->add('audit',['title' => $action, 'actor' => $this->user->name, 'ref' => $m->id ?? $r->id],$a);
        });

        return back();
    }
}
