import assert from "node:assert/strict";
import http from "node:http";
import { existsSync, readFileSync, statSync } from "node:fs";
import { dirname, extname, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { fixtureResponse, fixtureState } from "./browser-fixtures.mjs";

// Read the existing build only. All API responses are isolated fixtures, so this
// can run after a build without contacting a real customer/payment endpoint.
const project = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const publicRoot = resolve(project, "../../public");
const dist = resolve(project, "dist");
assert.ok(existsSync(resolve(dist, "index.html")), "Build the client first");
const state = fixtureState();
let amount = "128.00";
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
const server = http.createServer(async (req, res) => {
  try {
    const url = new URL(req.url, "http://127.0.0.1");
    if (url.pathname.startsWith("/v1/client/")) {
      assert.equal(req.method, "GET", "The responsive audit only reads APIs");
      const path = url.pathname.slice("/v1/client".length);
      const payload = fixtureResponse(path, "GET", {}, true, state);
      if (path === "/dashboard") {
        payload.data.balance = amount;
        payload.data.activity.payments30 = amount;
      }
      res.writeHead(200, { "Content-Type": "application/json" });
      res.end(JSON.stringify(payload));
      return;
    }
    const asset = url.pathname.startsWith("/client/assets/");
    const theme = url.pathname.startsWith("/themes/");
    const root = theme ? publicRoot : dist;
    const path = asset
      ? resolve(root, "." + url.pathname.slice("/client".length))
      : theme
        ? resolve(root, "." + url.pathname)
        : resolve(root, "index.html");
    if (
      !path.startsWith(root + "/") ||
      !existsSync(path) ||
      !statSync(path).isFile()
    ) {
      res.writeHead(404);
      res.end("Not found");
      return;
    }
    res.writeHead(200, {
      "Content-Type": mime[extname(path)] ?? "application/octet-stream",
    });
    res.end(readFileSync(path));
  } catch (error) {
    res.writeHead(500);
    res.end(String(error));
  }
});
await new Promise((done) => server.listen(0, "127.0.0.1", done));
const origin = `http://127.0.0.1:${server.address().port}`;
let browser;
let cases = 0;
async function readGeometry(page) {
  return page.evaluate(() => {
    const box = (node) => {
      const rect = node.getBoundingClientRect();
      return {
        x: rect.x,
        y: rect.y,
        width: rect.width,
        right: rect.right,
        bottom: rect.bottom,
      };
    };
    const value = (selector) => {
      const node = document.querySelector(selector);
      const range = document.createRange();
      range.selectNodeContents(node);
      const style = getComputedStyle(node);
      return {
        text: node.textContent.trim(),
        font: parseFloat(style.fontSize),
        box: box(node),
        parent: box(node.parentElement),
        lines: [...range.getClientRects()].map((rect) => ({
          x: rect.x,
          right: rect.right,
        })),
        clipped: node.scrollWidth > node.clientWidth + 1,
        overflow: style.textOverflow,
        whiteSpace: style.whiteSpace,
      };
    };
    return {
      balance: value(".dashboard-fund.is-amount > strong"),
      activity: value(".dashboard-activity-amount strong"),
      side: box(document.querySelector(".dashboard-side")),
      grid: box(document.querySelector(".dashboard-activity")),
      amountTile: box(document.querySelector(".dashboard-activity-amount")),
      firstTile: box(document.querySelector(".dashboard-activity > a")),
      pageOverflow:
        document.documentElement.scrollWidth > window.innerWidth + 1,
    };
  });
}
async function waitForFit(page) {
  await page.waitForFunction(
    () =>
      document.querySelector(".dashboard-activity-amount strong")?.dataset
        .fitted === "1",
  );
  await page.evaluate(
    () =>
      new Promise((resolve) =>
        requestAnimationFrame(() => requestAnimationFrame(resolve)),
      ),
  );
}
function assertValue(value, label) {
  assert.ok(value.font >= 16, `${label}: remains readable`);
  assert.equal(value.clipped, false, `${label}: is not clipped`);
  assert.notEqual(value.overflow, "ellipsis", `${label}: no abbreviation`);
  assert.ok(value.lines.length > 0, `${label}: remains visible`);
  for (const line of value.lines)
    assert.ok(
      line.x >= value.parent.x - 1 && line.right <= value.parent.right + 1,
      `${label}: stays in its own column`,
    );
}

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
  for (const width of [320, 390, 768, 992, 1440]) {
    const context = await browser.newContext({
      viewport: { width, height: 844 },
      locale: "zh-CN",
      reducedMotion: "reduce",
    });
    await context.addInitScript(() =>
      sessionStorage.setItem("zjmf.client.bearer", "fixture.bearer"),
    );
    await context.route("**/*", (route) => {
      const url = new URL(route.request().url());
      return url.origin === origin || ["data:", "blob:"].includes(url.protocol)
        ? route.continue()
        : route.abort();
    });
    const page = await context.newPage();
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    for (amount of ["128.00", "100013.98", "99999999.99", "999999999999.99"]) {
      await page.goto(`${origin}/client/dashboard`);
      await page.locator(".dashboard-activity-amount strong").waitFor();
      await waitForFit(page);
      const geometry = await readGeometry(page);
      const label = `${width}px / ${amount}`;
      const formatted = Number(amount).toLocaleString("zh-CN", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });
      assert.equal(geometry.balance.text, `¥${formatted}元`, label);
      assert.equal(geometry.activity.text, formatted, label);
      assert.equal(geometry.pageOverflow, false, label);
      for (const [key, value] of Object.entries({
        balance: geometry.balance,
        activity: geometry.activity,
      })) {
        assertValue(value, `${label}: ${key}`);
      }
      if (geometry.side.width <= 340) {
        assert.ok(
          geometry.amountTile.y >= geometry.firstTile.bottom - 1,
          `${label}: a narrow sidebar gives the amount its own row`,
        );
        assert.ok(
          Math.abs(geometry.amountTile.width - geometry.grid.width) < 1,
          `${label}: the monetary row uses the available width`,
        );
      } else {
        assert.ok(
          Math.abs(
            (geometry.amountTile.y + geometry.amountTile.bottom) / 2 -
              (geometry.firstTile.y + geometry.firstTile.bottom) / 2,
          ) < 1,
          `${label}: the regular desktop/mobile layout keeps three columns`,
        );
        // Side by side, the monetary column must stay wide enough to show a
        // full amount at the preferred size instead of shrinking the text.
        assert.ok(
          geometry.amountTile.width >= 134,
          `${label}: the monetary column keeps at least 134px`,
        );
      }
      if (width === 1440 && amount === "999999999999.99") {
        assert.equal(
          geometry.activity.font,
          16,
          `${label}: stop at the readable floor`,
        );
        assert.equal(
          geometry.activity.whiteSpace,
          "normal",
          `${label}: wrap at the floor`,
        );
        assert.ok(
          geometry.activity.lines.length > 1,
          `${label}: the full amount spans lines`,
        );
      }
      // Ordinary amounts read at the same size as the neighbouring counts.
      if (amount === "128.00" || amount === "100013.98")
        assert.equal(
          geometry.activity.font,
          26,
          `${label}: a fitting amount keeps the preferred 26px`,
        );
      assert.deepEqual(errors, [], `${label}: no JS errors`);
      console.log(
        `${label}: balance ${geometry.balance.font.toFixed(2)}px; activity ${geometry.activity.font.toFixed(2)}px`,
      );
      cases++;
    }
    await context.close();
  }
  for (const width of [1200, 1280, 1440]) {
    amount = "99999999.99";
    const context = await browser.newContext({
      viewport: { width, height: 844 },
      locale: "zh-CN",
      reducedMotion: "reduce",
    });
    await context.addInitScript(() =>
      sessionStorage.setItem("zjmf.client.bearer", "fixture.bearer"),
    );
    await context.route("**/*", (route) =>
      new URL(route.request().url()).origin === origin
        ? route.continue()
        : route.abort(),
    );
    const page = await context.newPage();
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto(`${origin}/client/dashboard`);
    await waitForFit(page);
    const before = await readGeometry(page);
    assertValue(before.activity, `${width}px initial`);
    await page
      .getByRole("button", { name: "收起导航菜单", exact: true })
      .click();
    await page.waitForFunction(
      () =>
        Math.abs(
          document.querySelector("#client-sidebar").getBoundingClientRect()
            .width - 70,
        ) < 0.1,
    );
    await waitForFit(page);
    const collapsed = await readGeometry(page);
    assertValue(collapsed.activity, `${width}px collapsed`);
    assert.equal(collapsed.pageOverflow, false);
    assert.equal(collapsed.activity.text, "99,999,999.99");
    if (before.side.width <= 340)
      assert.ok(
        collapsed.activity.font < before.activity.font,
        `${width}px: refit when the amount moves into a narrower column`,
      );
    else
      assert.ok(
        collapsed.activity.font > before.activity.font,
        `${width}px: restore a larger font when room increases`,
      );
    await page
      .getByRole("button", { name: "展开导航菜单", exact: true })
      .click();
    await page.waitForFunction(
      () =>
        Math.abs(
          document.querySelector("#client-sidebar").getBoundingClientRect()
            .width - 230,
        ) < 0.1,
    );
    await waitForFit(page);
    const expanded = await readGeometry(page);
    assertValue(expanded.activity, `${width}px expanded`);
    assert.equal(expanded.pageOverflow, false);
    assert.ok(
      Math.abs(expanded.activity.font - before.activity.font) < 0.15,
      `${width}px: recover the initial size without a window resize`,
    );
    assert.deepEqual(errors, []);
    console.log(
      `${width}px sidebar: ${before.activity.font.toFixed(2)} → ${collapsed.activity.font.toFixed(2)} → ${expanded.activity.font.toFixed(2)}px`,
    );
    cases++;
    await context.close();
  }
  console.log(`PASS ${cases} responsive dashboard amount cases`);
} finally {
  await browser?.close();
  await new Promise((done) => server.close(done));
}
