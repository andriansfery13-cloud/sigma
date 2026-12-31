<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
const f = useForm({ email: "org_admin@sigma.test", password: "" });
</script>
<template>
    <main class="login">
        <form class="box" @submit.prevent="f.post('/login')">
            <div class="brand"><b>Σ</b>SIGMA</div>
            <small>Monitor. Analyze. Understand. Act.</small>
            <h1>Masuk ke ruang kerja</h1>
            <p>Lingkungan DEMO · Data simulasi</p>
            <label
                >Email<input
                    type="email"
                    v-model="f.email"
                    required
                    autocomplete="username" /></label
            ><label
                >Kata sandi<input
                    type="password"
                    v-model="f.password"
                    required
                    autocomplete="current-password"
            /></label>
            <p role="alert">{{ Object.values(f.errors)[0] }}</p>
            <button :disabled="f.processing">Masuk →</button>
        </form>
    </main>
</template>
