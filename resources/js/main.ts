import "../css/app.css";
import { createInertiaApp } from "@inertiajs/vue3";
import { createApp, h } from "vue";
import Login from "./Login.vue";
import App from "./App.vue";
createInertiaApp({
    resolve: (name) => (name === "Login" ? Login : App),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el!);
    },
});
