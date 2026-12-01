import assert from "node:assert/strict";
import { existsSync, mkdirSync, readFileSync } from "node:fs";
import { dirname, resolve, extname } from "node:path";
import { fileURLToPath } from "node:url";
import { spawn } from "node:child_process";
import { setTimeout as delay } from "node:timers/promises";
import { chromium } from "playwright";
import { fixtureState, fixtureResponse } from "./browser-fixtures.mjs";

const project = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const repo = resolve(project, "../..");
const origin = "http://127.0.0.1:4179";
const output = resolve(repo, "output/playwright/client-spa");
mkdirSync(output, { recursive: true });
const server = spawn(
  process.execPath,
  [
    resolve(project, "node_modules/vite/bin/vite.js"),
    "preview",
    "--host",
    "127.0.0.1",
    "--port",
    "4179",
    "--strictPort",
  ],
  { cwd: project, stdio: "pipe" },
);
let browser;
let checks = 0;
try {
  for (let i = 0; i < 100; i++) {
    try {
      const response = await fetch(origin + "/client/");
      if (response.ok) break;
    } catch {
      /* Wait for this isolated static server. */
    }
    if (i === 99) throw new Error("Preview server did not start");
    await delay(100);
  }
  browser = await chromium.launch({
    headless: true,
    ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH
      ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH }
      : existsSync("/opt/google/chrome/chrome")
        ? { executablePath: "/opt/google/chrome/chrome" }
        : {}),
    chromiumSandbox: process.getuid?.() !== 0,
  });
  for (const viewport of [
    { width: 1440, height: 1000 },
    { width: 390, height: 844 },
  ]) {
    const context = await browser.newContext({
      viewport,
      locale: "zh-CN",
      reducedMotion: "reduce",
    });
    const state = fixtureState();
    const errors = [];
    const page = await context.newPage();
    page.on("pageerror", (error) => {
      errors.push(error.message);
      console.error("Browser error:", error.message);
    });
    page.on("console", (message) => {
      if (["error", "warning"].includes(message.type()))
        console.error("Browser console:", message.text());
    });
    page.on("dialog", async (dialog) => {
      errors.push(`Unexpected native dialog: ${dialog.type()}`);
      await dialog.dismiss();
    });
    async function confirmOverlay(label) {
      const modal = page.getByRole("alertdialog");
      await modal.waitFor();
      assert.equal(
        await modal.evaluate((node) => node.contains(document.activeElement)),
        true,
        "Confirmation takes focus",
      );
      await page.keyboard.press("Shift+Tab");
      await page.keyboard.press("Tab");
      assert.equal(
        await modal.evaluate((node) => node.contains(document.activeElement)),
        true,
        "Confirmation traps focus",
      );
      await modal.getByRole("button", { name: label, exact: true }).click();
      await modal.waitFor({ state: "hidden" });
      checks++;
    }
    await context.route("**/v1/client/**", async (route) => {
      const request = route.request(),
        url = new URL(request.url());
      const body = request.postDataJSON() ?? {};
      const payload = fixtureResponse(
        url.pathname.slice("/v1/client".length),
        request.method(),
        body,
        Boolean(request.headers().authorization),
        state,
      );
      await route.fulfill({
        status: 200,
        contentType: "application/json",
        body: JSON.stringify(payload),
      });
    });
    await context.route("**/themes/**", async (route) => {
      const path = resolve(
        repo,
        "public" + decodeURI(new URL(route.request().url()).pathname),
      );
      if (
        !path.startsWith(resolve(repo, "public/themes") + "/") ||
        !existsSync(path)
      )
        throw new Error(`Theme asset missing: ${path}`);
      const types = {
        ".png": "image/png",
        ".jpg": "image/jpeg",
        ".svg": "image/svg+xml",
        ".webp": "image/webp",
      };
      await route.fulfill({
        contentType: types[extname(path)] ?? "application/octet-stream",
        body: readFileSync(path),
      });
    });
    await page.goto(origin + "/client/login");
    await page.locator(".auth-phone-row select").waitFor();
    assert.equal(
      await page.locator(".auth-phone-row select").inputValue(),
      "86",
      "Legacy +86 default country is normalized and selected",
    );
    checks++;
    await page.getByRole("tab", { name: "邮箱登录", exact: true }).click();
    await page.locator("#login-account").waitFor();
    assert.equal(
      await page
        .locator(".auth-card")
        .evaluate((node) => getComputedStyle(node).backdropFilter),
      "blur(5px)",
    );
    await page.screenshot({
      path: resolve(output, `login-${viewport.width}.png`),
      fullPage: true,
    });
    if (viewport.width >= 992) {
      assert.equal(
        Math.round(
          await page
            .locator(".auth-card")
            .evaluate((node) => node.getBoundingClientRect().width),
        ),
        376,
      );
      assert.equal(
        await page
          .locator("#login-password")
          .evaluate((node) => getComputedStyle(node).height),
        "48px",
      );
    }
    checks++;
    if (viewport.width <= 500) {
      const card = await page.locator(".auth-card").boundingBox();
      assert.ok(
        card.height < viewport.height * 0.75,
        "Mobile login card keeps its content height",
      );
      assert.ok(
        Math.abs(card.y + card.height / 2 - viewport.height / 2) < 1,
        "Mobile login card is vertically centered",
      );
      assert.equal(Math.round(card.width), viewport.width);
      assert.equal(await page.locator(".auth-topbar").isVisible(), false);
      checks++;
    }
    for (const path of ["register", "password/reset"]) {
      await page.goto(`${origin}/client/${path}`);
      await page.locator(".auth-main--single").waitFor();
      const cardWidth = (await page.locator(".auth-card").boundingBox()).width;
      assert.ok(
        Math.abs(
          cardWidth -
            (viewport.width < 768
              ? viewport.width * 0.93
              : (viewport.width - 24) / 2),
        ) < 1,
        `Single-column auth width ${path}`,
      );
      checks++;
      assert.equal(await page.locator(".auth-illustration").count(), 0);
      assert.equal(
        await page
          .locator(".auth-card")
          .evaluate((node) => getComputedStyle(node).backdropFilter),
        "blur(5px)",
      );
      checks++;
    }

    // The same guest cart survives logging in; the client submits explicit positions and a revision.
    await page.goto(origin + "/client/catalog");
    await page.locator(".commerce-product").first().waitFor();
    assert.equal(
      await page
        .locator(".commerce-product-grid")
        .evaluate(
          (node) =>
            getComputedStyle(node).gridTemplateColumns.split(" ").length,
        ),
      viewport.width < 576 ? 1 : 4,
    );
    assert.equal(
      await page
        .locator(".commerce-product h2")
        .first()
        .evaluate((node) => getComputedStyle(node).fontSize),
      "22px",
    );
    await page.screenshot({
      path: resolve(output, `catalog-${viewport.width}.png`),
      fullPage: true,
    });
    checks++;
    await page
      .getByRole("link", { name: /立即购买/ })
      .first()
      .click();
    await page
      .getByRole("button", { name: /加入购物车/ })
      .waitFor({ state: "visible" });
    await page.waitForFunction(
      () => !document.querySelector('button[type="submit"]')?.disabled,
    );
    if (viewport.width < 768) {
      assert.equal(
        await page
          .locator(".configuration-mobile-total")
          .evaluate((node) => getComputedStyle(node).position),
        "fixed",
      );
      assert.equal(
        Math.round(
          await page
            .locator(".configuration-mobile-total")
            .evaluate((node) => node.getBoundingClientRect().height),
        ),
        64,
      );
      checks++;
    }
    await page.screenshot({
      path: resolve(output, `configuration-${viewport.width}.png`),
      fullPage: true,
    });
    await page.getByRole("button", { name: /加入购物车/ }).click();
    await page.waitForURL("**/client/cart");
    await page.getByRole("checkbox").check();
    await page.screenshot({
      path: resolve(output, `cart-${viewport.width}.png`),
      fullPage: true,
    });
    if (viewport.width < 768) {
      assert.equal(
        await page
          .locator(".cart-mobile-total")
          .evaluate((node) => getComputedStyle(node).position),
        "fixed",
      );
      assert.equal(
        Math.round(
          await page
            .locator(".cart-mobile-total")
            .evaluate((node) => node.getBoundingClientRect().height),
        ),
        80,
      );
      checks++;
    }
    await page.getByRole("button", { name: /登录并结算/ }).click();
    await page.waitForURL("**/client/login?**");
    await page.getByRole("tab", { name: "邮箱登录", exact: true }).click();
    await page.locator("#login-account").fill("client@example.test");
    await page.locator("#login-password").fill("fixture-only-password");
    await page
      .locator("form")
      .first()
      .evaluate((form) => form.requestSubmit());
    await page.waitForURL("**/client/cart");
    await page.getByRole("checkbox").check();
    await page.getByRole("button", { name: /立即结算/ }).click();
    await page.waitForURL("**/client/payment/91");
    assert.deepEqual(state.checkouts[0].positions, [0]);
    assert.equal(state.checkouts[0].revision.length, 64);
    checks++;
    await page.getByRole("button", { name: "确认支付", exact: true }).click();
    const payment = page.frameLocator('iframe[title="支付网关专用页面"]');
    await payment.getByText("隔离支付文档").waitFor();
    assert.equal(await page.evaluate(() => window.__paymentEscape), undefined);
    assert.equal(
      await payment.locator("body").getAttribute("data-isolated"),
      "true",
    );
    checks++;
    await page.getByRole("button", { name: "使用余额", exact: true }).click();
    await page.getByRole("alertdialog").waitFor();
    const balanceBefore = state.requests.filter((request) =>
      request.path.endsWith("/balance"),
    ).length;
    await page.keyboard.press("Escape");
    await page.getByRole("alertdialog").waitFor({ state: "hidden" });
    assert.equal(
      state.requests.filter((request) => request.path.endsWith("/balance"))
        .length,
      balanceBefore,
      "Escape must not pay",
    );
    assert.equal(
      await page
        .getByRole("button", { name: "使用余额", exact: true })
        .evaluate((node) => node === document.activeElement),
      true,
      "Confirmation restores trigger focus",
    );
    checks++;
    await page.getByRole("button", { name: "使用余额", exact: true }).click();
    await confirmOverlay("确认支付");
    await page
      .getByRole("heading", { name: "支付成功", exact: true })
      .waitFor();
    checks++;

    const pages = [
      "dashboard",
      "services",
      "services/1",
      "services/1/renew",
      "services/1/upgrade",
      "services/1/cancel",
      "services/1/logs",
      "services/1/downloads",
      "services/1/reinstall",
      "services/1/password",
      "services/renew/batch?ids=1",
      "services/1/charts",
      "services/1/addons",
      "services/1/ssl",
      "services/1/module/snapshot",
      "services/1/cloud?section=snapshot",
      "services/1/cloud?section=security_groups",
      "services/1/cloud?section=setting",
      "services/1/cloud?section=nat_acl",
      "services/1/cloud?section=nat_web",
      "services/1/billing",
      "services/1/reinstall-status",
      "transfers",
      "checkout/complete",
      "billing",
      "balance/add",
      "transactions",
      "credit",
      "invoices",
      "contracts",
      "contracts/1",
      "tickets",
      "tickets/new",
      "tickets/1",
      "profile",
      "contacts",
      "security",
      "api",
      "verification",
      "affiliates",
      "messages",
      "logs",
      "news",
      "news/1",
      "knowledgebase",
      "knowledgebase/1",
      "downloads",
    ];
    for (const path of pages) {
      await page.goto(`${origin}/client/${path}`);
      await page.locator(".client-topbar").waitFor();
      await page.waitForLoadState("networkidle");
      assert.equal(
        await page.evaluate(
          () => document.documentElement.scrollWidth > window.innerWidth + 1,
        ),
        false,
        `Horizontal page overflow: ${path} @${viewport.width}`,
      );
      // Buttons and search fields must be themed, never UA-default widgets.
      const bareControls = await page.evaluate(() => {
        const out = [];
        for (const el of document.querySelectorAll("button")) {
          const cs = getComputedStyle(el);
          if (
            cs.backgroundColor === "rgb(239, 239, 239)" &&
            cs.borderStyle === "outset"
          )
            out.push(`button:${(el.textContent || "").trim().slice(0, 12)}`);
        }
        for (const el of document.querySelectorAll(
          'input:not([type=checkbox]):not([type=radio]):not([type=hidden])',
        )) {
          if (getComputedStyle(el).borderStyle === "inset")
            out.push(`input:${(el.getAttribute("aria-label") || "").slice(0, 12)}`);
        }
        return out;
      });
      assert.deepEqual(
        bareControls,
        [],
        `UA-default controls: ${path} @${viewport.width}`,
      );
      // Short pages must not leave the footer floating mid-viewport.
      const footerFloor = await page.evaluate(() => {
        const footer = document.querySelector(".client-footer");
        if (!footer) return true;
        const box = footer.getBoundingClientRect();
        return box.bottom >= window.innerHeight - 40 || document.body.scrollHeight > window.innerHeight + 40;
      });
      assert.equal(
        footerFloor,
        true,
        `Footer not anchored: ${path} @${viewport.width}`,
      );
      checks++;
      assert.equal(
        await page
          .locator(".client-topbar")
          .evaluate((node) => getComputedStyle(node).backdropFilter),
        "blur(5px)",
        `Topbar glass ${path} @${viewport.width}: ${JSON.stringify(await page.locator(".client-topbar").evaluate((node) => ({ blur: getComputedStyle(node).getPropertyValue("--glass-blur"), height: getComputedStyle(node).height, token: getComputedStyle(node).getPropertyValue("--topbar-height"), css: [...document.styleSheets].map((sheet) => sheet.href) })))}`,
      );
      assert.equal(
        await page
          .locator(".client-topbar")
          .evaluate((node) => getComputedStyle(node).position),
        "fixed",
      );
      checks++;
      if (path === "dashboard" && viewport.width >= 992) {
        assert.equal(
          await page
            .locator(".client-topbar")
            .evaluate((node) => getComputedStyle(node).height),
          "70px",
        );
        assert.equal(
          await page
            .locator("#client-sidebar")
            .evaluate((node) => getComputedStyle(node).width),
          "230px",
        );
        await page.getByRole("button", { name: "收起导航菜单" }).click();
        await page.waitForFunction(
          () =>
            Math.round(
              document.querySelector("#client-sidebar").getBoundingClientRect()
                .width,
            ) === 70,
        );
        await page.getByRole("button", { name: "展开导航菜单" }).click();
        await page.waitForFunction(
          () =>
            Math.round(
              document.querySelector("#client-sidebar").getBoundingClientRect()
                .width,
            ) === 230,
        );
        checks++;
      }
      if (path === "dashboard")
        await page.screenshot({
          path: resolve(output, `dashboard-${viewport.width}.png`),
          fullPage: true,
        });
      if (path === "dashboard") {
        const accountTrigger = page.locator(".client-user");
        await accountTrigger.click();
        await page.locator("#client-account-dropdown").waitFor();
        await page.keyboard.press("Tab");
        await page.keyboard.press("Escape");
        await page
          .locator("#client-account-dropdown")
          .waitFor({ state: "hidden" });
        assert.equal(
          await accountTrigger.evaluate(
            (node) => node === document.activeElement,
          ),
          true,
          "Account dropdown returns focus on Escape",
        );
        checks++;
      }
      if (path === "news/1")
        assert.equal(await page.evaluate(() => window.__xss), undefined);
    }
    await page.goto(origin + "/client/services/1/cloud?section=snapshot");
    await page.getByRole("button", { name: "恢复", exact: true }).click();
    await confirmOverlay("确认操作");
    await page
      .locator("#client-content")
      .getByText("操作已提交", { exact: true })
      .waitFor();
    assert.deepEqual(
      state.requests.find((request) =>
        request.path.endsWith("/cloud/actions/restoreSnap"),
      )?.body,
      { id: 71 },
    );
    checks++;
    await page.getByRole("button", { name: "安全组", exact: true }).click();
    await page.getByRole("button", { name: "查看规则", exact: true }).click();
    await page
      .getByRole("cell", { name: "192.0.2.0/24", exact: true })
      .waitFor();
    checks++;
    await page.getByRole("button", { name: "启动与 ISO", exact: true }).click();
    await page.getByRole("button", { name: "挂载 ISO", exact: true }).click();
    await confirmOverlay("确认操作");
    await page
      .locator("#client-content")
      .getByText("操作已提交", { exact: true })
      .waitFor();
    assert.deepEqual(
      state.requests.find((request) =>
        request.path.endsWith("/cloud/actions/mountIso"),
      )?.body,
      { id: "91" },
    );
    checks++;
    await page.getByRole("button", { name: "NAT 转发", exact: true }).click();
    await page
      .getByRole("textbox", { name: "名称", exact: true })
      .fill("浏览器测试规则");
    await page.getByRole("button", { name: "创建转发", exact: true }).click();
    await confirmOverlay("确认操作");
    await page
      .locator("#client-content")
      .getByText("操作已提交", { exact: true })
      .waitFor();
    assert.deepEqual(
      state.requests.find((request) =>
        request.path.endsWith("/cloud/actions/addNatAcl"),
      )?.body,
      { name: "浏览器测试规则", ext_port: 0, int_port: 22, protocol: 1 },
    );
    checks++;
    if (viewport.width < 992) {
      const trigger = page.getByRole("button", { name: "打开导航菜单" });
      await trigger.click();
      const drawer = page.getByRole("dialog", { name: "导航", exact: true });
      await drawer.waitFor();
      assert.equal(
        await drawer.evaluate((node) => node.contains(document.activeElement)),
        true,
      );
      await page.keyboard.press("Shift+Tab");
      await page.keyboard.press("Tab");
      assert.equal(
        await drawer.evaluate((node) => node.contains(document.activeElement)),
        true,
      );
      await page.keyboard.press("Escape");
      await drawer.waitFor({ state: "hidden" });
      assert.equal(await page.locator("#client-sidebar").count(), 0);
      assert.equal(
        await trigger.evaluate((node) => node === document.activeElement),
        true,
      );
      checks++;
    }
    assert.deepEqual(state.unhandled, []);
    assert.deepEqual(errors, []);
    console.log(
      `Verified ${pages.length} pages and checkout at ${viewport.width}px`,
    );
    await context.close();
  }
  console.log(
    `PASS ${checks} desktop/mobile checks; guest cart→login→checkout→isolated payment→balance; cloud restore/security/ISO/NAT actions; 47 module page states; no JS errors or page overflow.`,
  );
} finally {
  await browser?.close();
  server.kill("SIGTERM");
}
