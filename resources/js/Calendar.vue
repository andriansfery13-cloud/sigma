<script setup lang="ts">
import { computed, ref } from "vue";
const props = defineProps<{ events: any[] }>();
const start = ref(new Date(Date.now() + 7 * 3600000));
const week = ref(false);
const day = 86400000;
function move(n: number) {
    let d = start.value;
    start.value = week.value
        ? new Date(+d + n * 7 * day)
        : new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + n, 1));
}
const cells = computed(() => {
    let d = start.value;
    const first = week.value
        ? d
        : new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1));
    const monday = +first - ((first.getUTCDay() + 6) % 7) * day;
    return Array.from({ length: week.value ? 7 : 42 }, (_, i) => {
        const t = new Date(monday + i * day);
        return {
            label: t.getUTCDate(),
            muted: t.getUTCMonth() != d.getUTCMonth(),
            items: props.events.filter(
                (e) =>
                    new Date(Date.parse(e.due) + 7 * 3600000)
                        .toISOString()
                        .slice(0, 10) == t.toISOString().slice(0, 10),
            ),
        };
    });
});
</script>
<template>
    <div class="box">
        <div class="line">
            <button @click="move(-1)" aria-label="Sebelumnya">←</button
            ><b>{{
                start.toLocaleString("id-ID", {
                    timeZone: "UTC",
                    month: "long",
                    year: "numeric",
                })
            }}</b
            ><button @click="move(1)" aria-label="Berikutnya">→</button
            ><button class="plain" @click="week = !week">
                {{ week ? "Bulanan" : "Mingguan" }}
            </button>
        </div>
        <div class="gridcal">
            <b v-for="d in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']">{{
                d
            }}</b>
            <div v-for="c in cells">
                <small :style="{ opacity: c.muted ? 0.45 : 1 }">{{
                    c.label
                }}</small>
                <p v-for="e in c.items">
                    {{
                        new Date(e.due).toLocaleTimeString("id-ID", {
                            timeZone: "Asia/Jakarta",
                            hour: "2-digit",
                            minute: "2-digit",
                        })
                    }}
                    {{ e.data.title }}
                </p>
            </div>
        </div>
        <small>Jadwal dan publikasi simulasi · WIB</small>
    </div>
</template>
<style scoped>
.gridcal {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    text-align: center;
    margin: 15px 0;
}
.gridcal > div {
    border: 1px solid var(--line);
    padding: 5px;
    min-height: 48px;
}
.gridcal p {
    background: #c7f1ff;
    color: #064667;
    font-size: 11px;
    overflow-wrap: anywhere;
}
</style>
