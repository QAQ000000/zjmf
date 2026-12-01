import assert from "node:assert/strict";
import http from "node:http";
import { existsSync, mkdirSync, readFileSync, statSync } from "node:fs";
import { dirname, extname, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { fixtureResponse, fixtureState, host } from "./browser-fixtures.mjs";

// Serve an existing static build. Every API is an isolated fixture; the suite
// never authenticates a real customer or operates a real device/payment.
const project = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const dist = resolve(project, "dist");
const publicRoot = resolve(project, "../../public");
const output = resolve(
  project,
  "../../output/playwright/service-detail-regression",
);
mkdirSync(output, { recursive: true });
assert.ok(existsSync(resolve(dist, "index.html")), "Build the client first");
const mime = {
  ".html": "text/html; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".json": "application/json",
  ".png": "image/png",
  ".jpg": "image/jpeg",
  ".svg": "image/svg+xml",
  ".woff": "font/woff",
  ".woff2": "font/woff2",
};
const server = http.createServer((req, res) => {
  const url = new URL(req.url, "http://127.0.0.1"),
    theme = url.pathname.startsWith("/themes/"),
    asset = url.pathname.startsWith("/client/assets/");
  const root = theme ? publicRoot : dist;
  const file = theme
    ? resolve(root, "." + url.pathname)
    : asset
      ? resolve(root, "." + url.pathname.slice("/client".length))
      : resolve(root, "index.html");
  if (
    !file.startsWith(root + "/") ||
    !existsSync(file) ||
    !statSync(file).isFile()
  ) {
    res.writeHead(404);
    res.end("Not found");
    return;
  }
  res.writeHead(200, {
    "Content-Type": mime[extname(file)] ?? "application/octet-stream",
  });
  res.end(readFileSync(file));
});
await new Promise((done) => server.listen(0, "127.0.0.1", done));
const origin = `http://127.0.0.1:${server.address().port}`;
let browser,
  checks = 0;
const names = { snapshot: "快照 / 备份", security_groups: "安全组" };
function profile(type, kind = type) {
  return {
    host: {
      ...host,
      type,
      product_name: `审计产品 ${kind}`,
      config_option: Array.from({ length: 6 }, (_, i) => ({
        key: `配置${i + 1}`,
        value: `${i + 1} 核`,
      })),
    },
    presentation: {
      kind,
      label: kind,
      module_candidate: type !== "ssl",
      downloads: false,
      usage: false,
      addons: false,
      nat: false,
      actions: {
        renew: false,
        upgrade_configuration: false,
        upgrade_product: false,
        cancel: false,
        auto_renew: false,
        transfer: false,
      },
      main: [],
    },
  };
}
const emptyPanel = () => ({
  controls: [],
  console: [],
  areas: [],
  charts: [],
  chart_available: false,
  power: false,
  main: [],
});
const cloudPanel = () => ({
  ...emptyPanel(),
  controls: [{ type: "default", function: "on", name: "开机" }],
  power: true,
  areas: [
    { key: "snapshot", name: names.snapshot, renderer: "cloud" },
    { key: "security_groups", name: names.security_groups, renderer: "cloud" },
  ],
});
try {
  browser = await chromium.launch({
    headless: true,
    ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH
      ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH }
      : existsSync("/opt/google/chrome/chrome")
        ? { executablePath: "/opt/google/chrome/chrome" }
        : {}),
    chromiumSandbox: process.getuid?.() !== 0,
  });
  for (const width of [1440, 390]) {
    const context = await browser.newContext({
      viewport: { width, height: 900 },
      locale: "zh-CN",
      reducedMotion: "no-preference",
    });
    await context.addInitScript(() =>
      sessionStorage.setItem("zjmf.client.bearer", "isolated.fixture"),
    );
    let detail = profile("dcimcloud"),
      panel = emptyPanel(),
      requests = [],
      slowPanel = false,
      releasePanel,
      waitForPanel;
    const fixture = fixtureState(),
      errors = [],
      page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on("pageerror", (e) => errors.push(e.message));
    await context.route("**/*", (route) => {
      const url = new URL(route.request().url());
      return url.origin === origin || ["data:", "blob:"].includes(url.protocol)
        ? route.continue()
        : route.abort();
    });
    await context.route("**/v1/client/**", async (route) => {
      const req = route.request(),
        path = new URL(req.url()).pathname.slice("/v1/client".length);
      requests.push(path);
      assert.equal(
        req.method(),
        "GET",
        "Service presentation checks must not mutate a host",
      );
      let result;
      if (path === "/hosts/1/presentation")
        result = { status: 200, data: structuredClone(detail) };
      else if (path === "/hosts/1/panel") {
        const data = structuredClone(panel);
        if (slowPanel) {
          waitForPanel?.();
          await new Promise((done) => {
            releasePanel = done;
          });
        }
        result = { status: 200, data };
      } else result = fixtureResponse(path, "GET", {}, true, fixture);
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify(result),
      });
    });
    for (const [type, kind] of [
      ["hostingaccount", "general"],
      ["server", "dedicated"],
      ["cloud", "cloud"],
      ["dcimcloud", "dcimcloud"],
      ["dcim", "dcim"],
      ["dcim", "bms"],
      ["software", "software"],
      ["cdn", "general"],
      ["other", "general"],
      ["ssl", "ssl"],
    ]) {
      detail = profile(type, kind);
      detail.presentation.module_candidate = false;
      requests = [];
      await page.goto(`${origin}/client/services/1`);
      await page
        .locator(`.service-summary[data-service-kind="${kind}"]`)
        .waitFor();
      assert.equal(
        await page.getByRole("tab", { name: "控制面板", exact: true }).count(),
        0,
        `${width}/${kind}: no unrelated control panel`,
      );
      assert.equal(
        await page
          .getByRole("tab", { name: "流量包 / 重装次数", exact: true })
          .count(),
        0,
        `${width}/${kind}: no add-on false positive`,
      );
      assert.equal(
        requests.some(
          (path) =>
            path.endsWith("/panel") ||
            path.includes("/addons") ||
            path.endsWith("/module/status"),
        ),
        false,
        `${width}/${kind}: no inappropriate API reads`,
      );
      if (["dedicated", "cloud", "dcimcloud", "dcim", "bms"].includes(kind)) {
        const summary = page.locator(
          `.service-summary[data-service-kind="${kind}"]`,
        );
        assert.equal(
          await summary.getByText("月付", { exact: true }).count(),
          1,
          `${width}/${kind}: billing cycle uses the server label`,
        );
        assert.equal(
          await summary.getByText("monthly", { exact: true }).count(),
          0,
          `${width}/${kind}: no untranslated billing cycle`,
        );
      }
      if (type === "ssl")
        await page.getByText("example.test", { exact: true }).first().waitFor();
      assert.equal(
        await page.evaluate(
          () => document.documentElement.scrollWidth > innerWidth + 1,
        ),
        false,
        `${width}/${kind}: no horizontal overflow`,
      );
      checks++;
    }
    detail = profile("dcimcloud");
    panel = cloudPanel();
    requests = [];
    slowPanel = true;
    const pending = new Promise((done) => {
      waitForPanel = done;
    });
    await page.goto(`${origin}/client/services/1`);
    await Promise.race([
      pending,
      new Promise((_, reject) =>
        setTimeout(
          () => reject(new Error("Capability discovery did not start")),
          10000,
        ).unref(),
      ),
    ]);
    await page.locator("[data-module-loading]").waitFor();
    assert.equal(
      await page.getByText("当前服务未开放控制操作。", { exact: true }).count(),
      0,
      "Pending capabilities do not flash an empty state",
    );
    assert.equal(
      (await page
        .getByText(detail.host.product_name, { exact: true })
        .count()) > 0,
      true,
      "Product summary remains while a module loads",
    );
    await page.screenshot({
      path: resolve(output, `module-loading-${width}.png`),
      fullPage: true,
    });
    slowPanel = false;
    releasePanel();
    waitForPanel = undefined;
    await page
      .getByRole("tab", { name: names.snapshot, exact: true })
      .waitFor();
    assert.equal(
      await page
        .getByText(`${names.snapshot} · 只读预览`, { exact: true })
        .count(),
      0,
      "Native cloud tab has one entry",
    );
    assert.equal(
      requests.some(
        (path) => path.includes("/cloud/") || path.endsWith("/module/status"),
      ),
      false,
      "Discovering tabs does not fetch hidden panel data",
    );
    checks++;
    await page.getByRole("tab", { name: names.snapshot, exact: true }).click();
    await page.getByText("系统快照", { exact: true }).waitFor();
    await page.waitForURL(/tab=cloud(%3A|:)snapshot/);
    assert.equal(
      await page.locator(".service-detail[data-service-kind]").count(),
      1,
      "Cloud tab keeps the service shell",
    );
    assert.equal(
      requests.filter((path) => path === "/hosts/1/panel").length,
      1,
      "Embedded cloud area reuses discovered capabilities",
    );
    await page.locator("[data-service-panel]").evaluate(async (node) => {
      await new Promise((done) =>
        requestAnimationFrame(() => requestAnimationFrame(done)),
      );
      await Promise.all(
        node
          .getAnimations({ subtree: true })
          .filter(
            (animation) =>
              animation.effect?.getComputedTiming().iterations !== Infinity,
          )
          .map((animation) => animation.finished.catch(() => {})),
      );
    });
    await page.screenshot({
      path: resolve(output, `snapshot-${width}.png`),
      fullPage: true,
    });
    await page.getByRole("tab", { name: "基本信息", exact: true }).click();
    await page.goBack();
    await page.getByText("系统快照", { exact: true }).waitFor();
    assert.equal(
      new URL(page.url()).searchParams.get("tab"),
      "cloud:snapshot",
      "Browser history restores the active panel",
    );
    checks++;
    await page.getByRole("tab", { name: "基本信息", exact: true }).click();
    const extra = page.locator("[data-config-options] .service-overview__more");
    assert.ok(
      parseFloat(
        await extra.evaluate(
          (node) => getComputedStyle(node).transitionDuration,
        ),
      ) > 0,
      "Configuration expands with a real CSS transition",
    );
    assert.equal(
      await extra.getAttribute("aria-hidden"),
      "true",
      "Additional configuration starts collapsed",
    );
    await page
      .getByRole("button", { name: "查看更多信息", exact: true })
      .click();
    await page.getByText("配置6", { exact: true }).waitFor();
    await page.emulateMedia({ reducedMotion: "reduce" });
    assert.ok(
      parseFloat(
        await extra.evaluate(
          (node) => getComputedStyle(node).transitionDuration,
        ),
      ) <= 0.00001,
      "Reduced motion limits the actual configuration transition to 0.01ms",
    );
    await page
      .getByRole("button", { name: "收起更多信息", exact: true })
      .click();
    await page.waitForFunction(
      () =>
        document
          .querySelector("[data-config-options] .service-overview__more")
          ?.getBoundingClientRect().height < 1,
    );
    assert.equal(
      await page.evaluate(
        () => matchMedia("(prefers-reduced-motion: reduce)").matches,
      ),
      true,
      "Reduced-motion preference is preserved",
    );
    assert.equal(
      await page.evaluate(
        () => document.documentElement.scrollWidth > innerWidth + 1,
      ),
      false,
      "Configuration does not overflow",
    );
    assert.deepEqual(errors, [], "Service tabs produce no JS errors");
    assert.deepEqual(
      fixture.unhandled,
      [],
      "Embedded reads use supported fixture endpoints",
    );
    checks++;
    await context.close();
  }
  console.log(
    `PASS ${checks} service-detail desktop/mobile product, lazy-loading, history and motion scenarios`,
  );
} finally {
  await browser?.close();
  await new Promise((done) => server.close(done));
}
