import { chromium } from "@playwright/test";
import fs from "node:fs";
const b = await chromium.launch({ channel: "chrome" }),
    p = await b.newPage();
p.setDefaultTimeout(4500);
p.on("pageerror", (e) => console.log(e.message));
p.on("response", (r) => {
    if (r.status() >= 400) console.log(r.status(), r.url());
});
try {
    await p.goto("http://127.0.0.1:8127/login");
    await p
        .locator("input[type=password]")
        .fill(fs.readFileSync("storage/demo-password.txt", "utf8").trim());
    await p.locator("button").click();
    await p.locator("canvas").waitFor();
    console.log((await p.locator("main").innerText()).slice(0, 410));
    await p.setViewportSize({ width: 390, height: 844 });
    await p.getByLabel("Tema").click();
    await p.getByLabel("Menu", { exact: true }).click();
    await p.getByText("Kotak Masuk", { exact: true }).click();
    await p.getByText("Buka", { exact: true }).first().click();
    await p.getByText("Buat tiket", { exact: true }).first().waitFor();
    console.log("mobile inbox OK");
} finally {
    await b.close();
}
