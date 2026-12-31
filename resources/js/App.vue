<script setup lang="ts">
import {
    ref,
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";
import Calendar from "./Calendar.vue";
import { router, useForm } from "@inertiajs/vue3";
import {
    LayoutDashboard,
    PenLine,
    CalendarDays,
    Images,
    Inbox,
    Tags,
    ChartNoAxesCombined,
    Activity,
    TrendingUp,
    Bell,
    ClipboardList,
    FileChartColumn,
    MessageSquareText,
    Settings,
    History,
    Menu,
    Moon,
    LogOut,
    Eye,
    Users,
    Heart,
    MessageCircle,
    Ticket,
    Radio,
    Search,
    Sun,
} from "lucide-vue-next";
import { init, use } from "echarts/core";
import { LineChart } from "echarts/charts";
import { GridComponent, TooltipComponent } from "echarts/components";
import { CanvasRenderer } from "echarts/renderers";
use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);
const p = defineProps<{
    events: any[];
    versions: any[];
    page: string;
    name: string;
    org: number;
    orgs: any[];
    permissions: string[];
    account: string;
    accounts: any[];
    days: number;
    stats: any;
    metrics: any[];
    rows: any;
    filters: any;
    issues: any;
    media: any[];
    members: any[];
    categories: any[];
}>();
const can = (prefix: string) => p.permissions.some((x) => x.startsWith(prefix));
const nav: any[] = [
    ["dashboard", "Ringkasan", LayoutDashboard, ""],
    ["contents", "Studio Konten", PenLine, "posts.create"],
    ["calendar", "Publikasi", CalendarDays, "posts."],
    ["media", "Pustaka Media", Images, "posts.create"],
    ["inbox", "Kotak Masuk", Inbox, "comments.read"],
    ["categories", "Kategori", Tags, "comments.classify"],
    ["complaints", "Pengaduan", ClipboardList, "complaints."],
    ["analytics", "Analitik", ChartNoAxesCombined, "analytics"],
    ["viral", "Momentum Konten", Activity, "analytics"],
    ["trends", "Tren", TrendingUp, "analytics"],
    ["alerts", "Peringatan", Bell, "analytics"],
    ["reports", "Laporan", FileChartColumn, "reports"],
    ["assistant", "Asisten Data", MessageSquareText, "analytics"],
    ["settings", "Administrasi", Settings, "settings"],
    ["audit", "Log Aktivitas", History, "audit"],
];
const title = computed(() => nav.find((n) => n[0] == p.page)?.[1]);
const dark = ref(localStorage.theme == "dark"),
    fold = ref(false),
    q = ref(p.filters.q || ""),
    message = ref(""),
    chart = ref(),
    question = ref(""),
    answer = ref("");
const selected = ref<any>(null),
    mediaFile = ref<any>(),
    threshold = ref(
        p.accounts.find((a) => a.account == p.account)?.data.threshold ?? 10,
    );
const initial = () => ({
    id: null,
    title: "",
    caption: "",
    note: "",
    department: "",
    assigned: null,
    category: "",
    sentiment: "Netral",
    priority: 1,
    active: true,
    media: null,
    due: "",
    rights: false,
    file: null,
    next: "",
});
const f = useForm<any>(initial());
function edit(r: any = null) {
    f.reset();
    f.clearErrors();
    selected.value = r;
    if (r) {
        Object.assign(f, {
            id: r.id,
            title: r.data.title,
            caption: r.data.caption || "",
            media: r.data.media || null,
            category: r.data.category || "",
            sentiment: r.data.sentiment || "Netral",
            note: r.data.reply || r.data.note || "",
            assigned: r.data.assigned || null,
            priority: p.page == "inbox" ? "normal" : r.data.priority || 1,
            active: r.status == "aktif",
        });
    }
    message.value = "";
}
function act(action: string, r: any = null, extra: any = {}) {
    f.transform((d: any) => ({
        ...d,
        id: r?.id || d.id,
        account: p.account || "Instagram",
        ...extra,
    })).post("/action/" + action, {
        preserveScroll: true,
        onSuccess: () => {
            edit();
            message.value = "Perubahan tersimpan · DEMO";
            if (mediaFile.value) mediaFile.value.value = "";
        },
    });
}
function link(page: string, extra: any = {}) {
    return (
        "/" +
        page +
        "?" +
        new URLSearchParams({
            ...(p.account ? { account: p.account } : {}),
            days: String(p.days),
            ...extra,
        })
    );
}
function filter(extra: any) {
    router.visit(link(p.page, { ...p.filters, ...extra }));
}
const date = (t: string) =>
    new Date(t).toLocaleString("id-ID", {
        timeZone: "Asia/Jakarta",
        day: "numeric",
        month: "short",
        hour: "2-digit",
        minute: "2-digit",
    });
const fmt = (n: any) => (n == null ? "N/A" : n.toLocaleString("id-ID"));
const states: any = {
    draft: "Draf",
    in_review: "Dalam tinjauan",
    approved: "Disetujui",
    scheduled: "Terjadwal",
    published: "Terbit",
    new: "Baru",
    verified: "Terverifikasi",
    assigned: "Ditugaskan",
    in_progress: "Diproses",
    resolved: "Teratasi",
    closed: "Ditutup",
    rejected: "Ditolak",
    duplicate: "Duplikat",
};
const flow: any = {
    new: ["verified", "rejected", "duplicate"],
    verified: ["assigned"],
    assigned: ["in_progress"],
    in_progress: ["resolved"],
    resolved: ["closed", "in_progress"],
    closed: ["in_progress"],
    duplicate: ["new"],
    rejected: ["new"],
};
const info = [
    "Jumlah tayangan harian",
    "Akun unik pada hari terakhir",
    "Suka, komentar, bagikan dan simpan dibagi tayangan (%)",
    "Jumlah pengikut pada pengamatan terakhir",
    "Jumlah komentar dalam snapshot harian",
    "Tiket aktif yang dapat Anda akses, semua tanggal",
];
const overview = computed(() =>
    ["dashboard", "analytics", "reports", "assistant"].includes(p.page),
);
let graph: any;
function plot() {
    graph?.dispose();
    graph = null;
    if (!chart.value) return;
    graph = init(chart.value);
    graph.setOption({
        grid: { left: 47, top: 16, right: 18, bottom: 32 },
        tooltip: { trigger: "axis" },
        xAxis: {
            type: "category",
            boundaryGap: false,
            data: p.metrics.map((m) => date(m.created_at).split(",")[0]),
            axisLabel: { color: "#8192a9", hideOverlap: true },
            axisLine: { show: false },
            axisTick: { show: false },
        },
        yAxis: {
            type: "value",
            axisLabel: { color: "#8192a9" },
            splitLine: { lineStyle: { color: "#94a3b833", type: "dashed" } },
        },
        series: [
            {
                name: "Tayangan",
                type: "line",
                smooth: 0.32,
                symbolSize: 6,
                showSymbol: false,
                lineStyle: { width: 3 },
                color: "#0ea5e9",
                areaStyle: {
                    color: {
                        type: "linear",
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: "#38bdf86b" },
                            { offset: 1, color: "#38bdf801" },
                        ],
                    },
                },
                data: p.metrics.map((m) => m.data.views),
            },
        ],
    });
}
const resize = () => graph?.resize();
onMounted(() => {
    plot();
    window.addEventListener("resize", resize);
});
watch(
    () => p.metrics,
    () => nextTick(plot),
);
onBeforeUnmount(() => {
    graph?.dispose();
    window.removeEventListener("resize", resize);
});
function ask() {
    const key = Object.keys(p.stats).find((k) =>
        question.value.toLowerCase().includes(k.toLowerCase().split(" ")[0]),
    );
    answer.value = key
        ? key +
          " · " +
          fmt(p.stats[key]) +
          " — " +
          p.account +
          ", " +
          p.days +
          " hari WIB, snapshot DEMO."
        : "Sebutkan tayangan, interaksi, pengikut, jangkauan, komentar atau tiket.";
}
const sorted = computed(() =>
    [...p.rows.data].sort(
        (a, b) => (b.data.views ?? -1) - (a.data.views ?? -1),
    ),
);
function theme() {
    dark.value = !dark.value;
    localStorage.theme = dark.value ? "dark" : "light";
}
</script>
<template>
    <div class="shell" :class="{ dark, fold }">
        <aside>
            <div class="brand"><b>Σ</b>SIGMA</div>
            <small>Monitor. Analyze. Understand. Act.</small>
            <nav>
                <template
                    v-for="([key, label, icon, perm], i) in nav"
                    :key="key"
                    ><template v-if="!perm || can(perm)">
                        <h5 v-if="[0, 1, 4, 7, 13].includes(i)">
                            {{
                                (
                                    {
                                        0: "Ruang kerja",
                                        1: "Konten",
                                        4: "Interaksi",
                                        7: "Intelijen",
                                        13: "Sistem",
                                    } as any
                                )[i]
                            }}
                        </h5>
                        <a :href="link(key)" :class="{ current: key == page }"
                            ><component :is="icon" :size="18" />{{ label }}</a
                        ></template
                    ></template
                >
            </nav>
            <div class="profile">
                <b>{{ name[0] }}</b>{{ name
                }}<button aria-label="Keluar" @click="router.post('/logout')">
                    <LogOut :size="17" />
                </button>
            </div>
        </aside>
        <section>
            <header>
                <button
                    aria-label="Menu"
                    class="plain"
                    @click="
                        fold = !fold;
                        nextTick(resize);
                    "
                >
                    <Menu :size="20" />
                </button>
                <select
                    aria-label="Instansi"
                    :value="org"
                    @change="
                        router.post('/switch', {
                            org: ($event.target as any).value,
                        })
                    "
                >
                    <option v-for="o in orgs" :value="o.id">
                        {{ o.name }}
                    </option>
                </select>
                <select
                    v-if="account"
                    aria-label="Akun"
                    :value="account"
                    @change="filter({ account: ($event.target as any).value })"
                >
                    <option v-for="a in accounts">{{ a.account }}</option>
                </select>
                <span class="grow"></span><span class="demo">DEMO</span
                ><small>WIB · UTC+7</small
                ><button class="plain" aria-label="Tema" @click="theme">
                    <component :is="dark ? Sun : Moon" :size="19" /></button
                ><a
                    v-if="can('analytics')"
                    :href="link('alerts')"
                    aria-label="Peringatan"
                    ><Bell :size="19"
                /></a>
            </header>
            <main>
                <div class="line">
                    <div>
                        <h1>{{ title }}</h1>
                        <p>
                            {{ account || "Belum ada akun" }} · Simulasi lokal
                            tanpa pengiriman eksternal
                        </p>
                    </div>
                    <select
                        v-if="
                            overview ||
                            ['inbox', 'trends', 'viral'].includes(page)
                        "
                        aria-label="Periode"
                        :value="days"
                        @change="filter({ days: ($event.target as any).value })"
                    >
                        <option v-for="n in [7, 14, 30]" :value="n">
                            {{ n }} hari terakhir
                        </option>
                    </select>
                </div>
                <div v-if="message" role="status">{{ message }}</div>
                <div role="alert" v-if="Object.keys(f.errors).length">
                    {{ Object.values(f.errors)[0] }}
                </div>
                <div v-if="!account && page != 'settings'" class="box">
                    Belum ada akun. Administrator dapat menghubungkan akun DEMO
                    di Administrasi.
                </div>
                <template v-else>
                    <template v-if="overview && can('analytics')">
                        <div v-if="page == 'assistant'" class="box">
                            <strong>Tanya metrik · Pencarian lokal</strong>
                            <form class="line" @submit.prevent="ask">
                                <input
                                    v-model="question"
                                    placeholder="Berapa jumlah tayangan?"
                                /><button>Tanya</button>
                            </form>
                            {{ answer }}
                        </div>
                        <div v-if="page == 'reports'" class="box">
                            <h2>Ekspor ringkasan periode</h2>
                            <div class="line">
                                <a
                                    v-for="format in [
                                        'pdf',
                                        'xlsx',
                                        'docx',
                                        'csv',
                                    ]"
                                    class="btn"
                                    :href="link('export', { format })"
                                    >{{ format.toUpperCase() }}</a
                                >
                            </div>
                        </div>
                        <div class="kpis">
                            <article
                                class="box"
                                v-for="(v, k, i) in stats"
                                :title="info[i]"
                            >
                                <component
                                    :is="
                                        [
                                            Eye,
                                            Radio,
                                            Heart,
                                            Users,
                                            MessageCircle,
                                            Ticket,
                                        ][i]
                                    "
                                    :size="18"
                                />
                                <p>{{ k }}</p>
                                <strong
                                    >{{ fmt(v)
                                    }}{{
                                        i == 2 && v != null ? "%" : ""
                                    }}</strong
                                >
                            </article>
                        </div>
                        <div class="split">
                            <article class="box">
                                <h2>Perkembangan tayangan</h2>
                                <p>Harian · {{ metrics.length }} pengamatan</p>
                                <div
                                    v-if="metrics.length"
                                    ref="chart"
                                    style="height: 235px"
                                ></div>
                                <p v-else>Belum ada snapshot.</p>
                                <details>
                                    <summary>Tabel dan definisi metrik</summary>
                                    <p v-for="(t, i) in info">
                                        {{ Object.keys(stats)[i] }} — {{ t }}
                                    </p>
                                    <table>
                                        <tr v-for="m in metrics">
                                            <td>{{ date(m.created_at) }}</td>
                                            <td>{{ fmt(m.data.views) }}</td>
                                        </tr>
                                    </table>
                                </details>
                            </article>
                            <article class="box">
                                <h2>Isu percakapan</h2>
                                <p>Sampel kotak masuk · {{ days }} hari</p>
                                <div v-for="(count, k) in issues" class="issue">
                                    <div class="line">
                                        {{ k }}<b>{{ count }}</b>
                                    </div>
                                    <progress
                                        :value="count"
                                        :max="
                                            Object.values(issues).reduce(
                                                (a: any, b: any) => a + b,
                                                0,
                                            ) as number
                                        "
                                    />
                                </div>
                                <p v-if="!Object.keys(issues).length">
                                    Belum ada komentar.
                                </p>
                            </article>
                        </div>
                        <div class="box">
                            <div class="line">
                                <h2>Performa konten</h2>
                                <a
                                    v-if="can('reports')"
                                    :href="link('export')"
                                    class="btn"
                                    >Unduh CSV</a
                                >
                            </div>
                            <div class="row" v-for="(r, i) in sorted">
                                <small>{{ i + 1 }}</small>
                                <div class="grow">
                                    {{ r.data.title }}
                                    <p>
                                        {{ date(r.created_at) }} ·
                                        {{ r.account }}
                                    </p>
                                </div>
                                <b>{{ fmt(r.data.views) }} tayangan</b>
                            </div>
                            <p v-if="!sorted.length">Belum ada publikasi.</p>
                        </div>
                        <p>
                            Snapshot DEMO ·
                            {{
                                metrics.length
                                    ? date(metrics.at(-1).created_at)
                                    : "N/A"
                            }}
                            WIB ·
                            {{
                                !metrics.length
                                    ? "Tidak tersedia"
                                    : Date.now() -
                                            Date.parse(
                                                metrics.at(-1).created_at,
                                            ) >
                                        86400000
                                      ? "Perlu diperbarui"
                                      : "Terkini"
                            }}
                            · N/A berarti data tidak tersedia.
                        </p>
                    </template>
                    <div v-else-if="page == 'dashboard'" class="box">
                        <h2>Selamat datang, {{ name }}</h2>
                        Pilih menu sesuai akses Anda.
                    </div>
                    <div v-if="page == 'settings'" class="box">
                        <h2>Akun sosial</h2>
                        <div class="row" v-for="a in ['Instagram', 'TikTok']">
                            <strong>{{ a }}</strong><span class="grow"
                                >API resmi belum diverifikasi</span
                            ><span
                                v-if="accounts.some((x) => x.account == a)"
                                class="chip"
                                >DEMO terhubung</span
                            ><button
                                v-else
                                @click="act('connect', null, { account: a })"
                            >
                                Hubungkan DEMO
                            </button>
                        </div>
                        <h2>Anggota instansi</h2>
                        <p v-for="u in members">{{ u.name }}</p>
                    </div>
                    <div v-if="page == 'contents'" class="split">
                        <form class="box" @submit.prevent="act('save')">
                            <h2>{{ f.id ? "Sunting" : "Buat" }} draf</h2>
                            <label
                                >Judul<input
                                    required
                                    v-model="f.title"
                                    maxlength="160" /></label
                            ><label
                                >Caption<textarea
                                    required
                                    rows="5"
                                    v-model="f.caption"
                                /></label
                            ><label
                                >Media<select v-model="f.media">
                                    <option :value="null">Tanpa media</option>
                                    <option v-for="m in media" :value="m.id">
                                        {{ m.data.title }}
                                    </option>
                                </select></label
                            ><button
                                type="button"
                                class="plain"
                                @click="
                                    f.caption =
                                        f.title +
                                        '\n\nSimak informasi berikut dan sampaikan pertanyaan Anda melalui kanal resmi.'
                                "
                            >
                                Gunakan templat lokal</button
                            ><button :disabled="f.processing">
                                Simpan draf
                            </button>
                        </form>
                        <div class="box">
                            <h2>Pratinjau · {{ account }}</h2>
                            <template v-for="m in media"
                                ><component
                                    v-if="m.id == f.media"
                                    :is="
                                        m.data.mime.startsWith('video')
                                            ? 'video'
                                            : 'img'
                                    "
                                    :src="m.url"
                                    controls
                            /></template>
                            <h3>{{ f.title || "Judul konten" }}</h3>
                            <p style="white-space: pre-wrap">
                                {{ f.caption || "Caption muncul di sini" }}
                            </p>
                            <hr />
                            <p>
                                Periksa fakta, hak penggunaan, dan aksesibilitas
                                sebelum mengajukan tinjauan.
                            </p>
                        </div>
                    </div>
                    <form
                        v-if="page == 'media'"
                        class="box"
                        @submit.prevent="act('upload')"
                    >
                        <h2>Unggah media privat</h2>
                        <input
                            type="file"
                            ref="mediaFile"
                            required
                            accept="image/png,image/jpeg,image/webp,video/mp4"
                            @change="f.file = ($event.target as any).files[0]"
                        /><input
                            placeholder="Tag media"
                            v-model="f.note"
                        /><label
                            ><input
                                type="checkbox"
                                required
                                v-model="f.rights"
                            />
                            Saya memiliki hak penggunaan media ini</label
                        ><progress
                            v-if="f.progress"
                            :value="f.progress.percentage"
                            max="100"
                        /><button>Unggah</button>
                    </form>
                    <form
                        v-if="page == 'categories'"
                        class="box"
                        @submit.prevent="act('category')"
                    >
                        <h2>{{ f.id ? "Edit" : "Tambah" }} kategori</h2>
                        <input
                            placeholder="Nama kategori"
                            v-model="f.title"
                            required
                        /><input
                            placeholder="Definisi dan contoh"
                            v-model="f.note"
                        /><label
                            >Prioritas<input
                                type="number"
                                min="1"
                                max="100"
                                v-model="f.priority" /></label
                        ><label
                            ><input type="checkbox" v-model="f.active" />
                            Aktif</label
                        ><button>Simpan kategori</button>
                    </form>
                    <form
                        v-if="page == 'alerts' && can('settings')"
                        class="box"
                        @submit.prevent="act('threshold', null, { threshold })"
                    >
                        <label
                            >Ambang komentar unik per kategori dalam 60
                            menit<input
                                type="number"
                                min="1"
                                v-model="threshold"
                        /></label>
                        <p>
                            Minimal 3 kali median pada jam yang sama selama 7
                            hari sebelumnya. Jeda 60 menit.
                        </p>
                        <button>Simpan ambang</button>
                    </form>
                    <div v-if="page == 'viral'" class="box">
                        Skor pascapublikasi belum tersedia. Diperlukan 20 konten
                        pembanding dengan usia dan format sama serta cakupan
                        minimal 60%.
                    </div>
                    <div v-if="page == 'trends'" class="box">
                        Belum ada sumber tren resmi terverifikasi.
                    </div>
                    <Calendar v-if="page == 'calendar'" :events="events" />
                    <template v-if="!overview && page != 'settings'">
                        <div class="box">
                            <form class="line" @submit.prevent="filter({ q })">
                                <input
                                    v-model="q"
                                    placeholder="Cari berdasarkan judul atau teks"
                                /><button aria-label="Cari">
                                    <Search :size="17" />
                                </button>
                            </form>
                            <div class="line" v-if="page == 'inbox'">
                                <select
                                    :value="filters.category || ''"
                                    @change="
                                        filter({
                                            category: ($event.target as any)
                                                .value,
                                        })
                                    "
                                >
                                    <option value="">Semua kategori</option>
                                    <option v-for="c in categories">
                                        {{ c.data.title }}
                                    </option></select
                                ><select
                                    :value="filters.sentiment || ''"
                                    @change="
                                        filter({
                                            sentiment: ($event.target as any)
                                                .value,
                                        })
                                    "
                                >
                                    <option value="">Semua sentimen</option>
                                    <option
                                        v-for="s in [
                                            'Positif',
                                            'Negatif',
                                            'Netral',
                                            'Campuran',
                                        ]"
                                    >
                                        {{ s }}
                                    </option>
                                </select>
                            </div>
                            <p v-if="!rows.total">Belum ada data yang cocok.</p>
                            <article
                                v-for="r in rows.data"
                                :key="r.id"
                                class="item"
                            >
                                <div class="row">
                                    <div class="grow">
                                        <strong>{{ r.data.title }}</strong>
                                        <p>
                                            {{ date(r.created_at) }} WIB ·
                                            {{
                                                r.data.actor ||
                                                r.data.category ||
                                                r.account ||
                                                r.data.tag
                                            }}
                                            {{ r.data.sentiment }}
                                            {{
                                                r.data.version
                                                    ? "· v" + r.data.version
                                                    : ""
                                            }}
                                        </p>
                                        <p v-if="r.due">
                                            {{
                                                page == "complaints"
                                                    ? "Batas SLA"
                                                    : "Jadwal"
                                            }}
                                            · {{ date(r.due) }} WIB
                                        </p>
                                    </div>
                                    <span class="chip">{{
                                        states[r.status] || r.status
                                    }}</span>
                                    <button
                                        class="plain"
                                        v-if="
                                            [
                                                'categories',
                                                'inbox',
                                                'complaints',
                                                'calendar',
                                                'contents',
                                            ].includes(page)
                                        "
                                        @click="
                                            edit(
                                                selected?.id == r.id ? null : r,
                                            )
                                        "
                                    >
                                        {{
                                            selected?.id == r.id
                                                ? "Tutup"
                                                : "Buka"
                                        }}
                                    </button>
                                </div>
                                <div
                                    v-if="
                                        page == 'alerts' &&
                                        can('settings') &&
                                        r.status != 'selesai'
                                    "
                                >
                                    <button
                                        v-if="r.status == 'baru'"
                                        @click="act('ack', r)"
                                    >
                                        Tinjau
                                    </button>
                                    <button @click="act('resolve', r)">
                                        Selesaikan
                                    </button>
                                </div>
                                <template v-if="page == 'media'"
                                    ><component
                                        :is="
                                            r.data.mime.startsWith('video')
                                                ? 'video'
                                                : 'img'
                                        "
                                        :src="
                                            media.find((m) => m.id == r.id)?.url
                                        "
                                        controls
                                    /><small
                                        >{{ fmt(r.data.size) }} byte ·
                                        {{ r.data.tag }}</small
                                    ></template
                                >
                                <template v-if="selected?.id == r.id"
                                    ><div class="detail">
                                        <template
                                            v-if="
                                                [
                                                    'calendar',
                                                    'contents',
                                                ].includes(page)
                                            "
                                            ><p>{{ r.data.caption }}</p>
                                            <details>
                                                <summary>Riwayat versi</summary>
                                                <p
                                                    v-for="v in versions.filter(
                                                        (v) =>
                                                            v.data.parent ===
                                                            r.id,
                                                    )"
                                                >
                                                    v{{ v.data.version }} ·
                                                    {{ v.data.caption }}
                                                </p>
                                            </details>
                                            <button
                                                v-if="
                                                    r.status == 'draft' &&
                                                    can('posts.create')
                                                "
                                                @click="act('submit')"
                                            >
                                                Ajukan tinjauan</button
                                            ><template
                                                v-if="
                                                    r.status == 'in_review' &&
                                                    can('posts.review')
                                                "
                                                ><button
                                                    @click="act('approve')"
                                                >
                                                    Setujui</button
                                                ><button
                                                    class="plain"
                                                    @click="act('reject')"
                                                >
                                                    Kembalikan
                                                </button></template
                                            ><template
                                                v-if="
                                                    r.status == 'approved' &&
                                                    can('posts.publish')
                                                "
                                                ><input
                                                    type="datetime-local"
                                                    v-model="f.due"
                                                /><button
                                                    @click="act('schedule')"
                                                >
                                                    Jadwalkan WIB
                                                </button></template
                                            ><button
                                                v-if="
                                                    r.status == 'scheduled' &&
                                                    can('posts.publish')
                                                "
                                                @click="act('cancel')"
                                            >
                                                Batalkan jadwal
                                            </button></template
                                        >
                                        <button
                                            v-if="page == 'categories'"
                                            @click="act('remove')"
                                        >
                                            Hapus kategori
                                        </button>
                                        <template v-if="page == 'inbox'"
                                            ><p>Konten · {{ r.data.post }}</p>
                                            <select v-model="f.category">
                                                <option v-for="c in categories">
                                                    {{ c.data.title }}
                                                </option></select
                                            ><select v-model="f.sentiment">
                                                <option
                                                    v-for="s in [
                                                        'Positif',
                                                        'Netral',
                                                        'Negatif',
                                                        'Campuran',
                                                        'Tidak diketahui',
                                                    ]"
                                                >
                                                    {{ s }}
                                                </option>
                                            </select></template
                                        >
                                        <select
                                            v-if="
                                                page == 'inbox' ||
                                                (page == 'complaints' &&
                                                    r.status == 'verified')
                                            "
                                            v-model="f.assigned"
                                        >
                                            <option :value="null">
                                                Pilih petugas
                                            </option>
                                            <option
                                                v-for="u in members"
                                                :value="u.id"
                                            >
                                                {{ u.name }}
                                            </option>
                                        </select>
                                        <template v-if="page == 'inbox'"
                                            ><button @click="act('label')">
                                                Simpan klasifikasi</button
                                            ><textarea
                                                placeholder="Draf balasan"
                                                v-model="f.note"
                                            /><button
                                                class="plain"
                                                @click="
                                                    f.note =
                                                        'Terima kasih atas informasinya. Mohon gunakan kanal resmi untuk menyampaikan detail pribadi.'
                                                "
                                            >
                                                Templat lokal</button
                                            ><button @click="act('reply')">
                                                Simpan balasan
                                            </button>
                                            <div v-if="!r.data.ticket">
                                                <select v-model="f.priority">
                                                    <option>normal</option>
                                                    <option>tinggi</option>
                                                    <option>
                                                        kritis
                                                    </option></select
                                                ><button @click="act('ticket')">
                                                    Buat tiket
                                                </button>
                                            </div>
                                            <p v-else>
                                                Tiket {{ r.data.ticket }}
                                            </p></template
                                        >
                                        <template v-if="page == 'complaints'"
                                            ><p>
                                                {{ r.id }} ·
                                                {{ r.data.priority }} ·
                                                {{ r.data.department }}
                                            </p>
                                            <p v-for="e in r.data.timeline">
                                                {{ date(e.at) }} ·
                                                {{ e.actor }} ·
                                                {{ states[e.status] }} —
                                                {{ e.note }}
                                            </p>
                                            <input
                                                v-if="r.status == 'verified'"
                                                v-model="f.department"
                                                placeholder="OPD"
                                            /><textarea
                                                v-model="f.note"
                                                placeholder="Catatan, alasan, atau penyelesaian"
                                            /><button
                                                v-for="n in flow[
                                                    r.status
                                                ].filter(
                                                    (x: string) =>
                                                        can(
                                                            'complaints.assign',
                                                        ) ||
                                                        [
                                                            'resolved',
                                                            'in_progress',
                                                        ].includes(x),
                                                )"
                                                @click="
                                                    act('transition', r, {
                                                        next: n,
                                                    })
                                                "
                                            >
                                                {{ states[n] }}
                                            </button></template
                                        >
                                    </div></template
                                >
                            </article>
                        </div></template
                    >
                    <div class="line" v-if="rows.last_page > 1">
                        <a v-if="rows.prev_page_url" :href="rows.prev_page_url"
                            >← Sebelumnya</a
                        >{{ rows.current_page }} / {{ rows.last_page
                        }}<a
                            v-if="rows.next_page_url"
                            :href="rows.next_page_url"
                            >Berikutnya →</a
                        >
                    </div>
                </template>
            </main>
        </section>
    </div>
</template>
