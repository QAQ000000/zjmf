// @vitest-environment node
import { afterEach, expect, it } from "vitest";
import {
  copyFileSync,
  existsSync,
  mkdtempSync,
  mkdirSync,
  readFileSync,
  rmSync,
  writeFileSync,
} from "node:fs";
import { execFileSync } from "node:child_process";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";

let root = "";
afterEach(() => {
  if (root) rmSync(root, { recursive: true, force: true });
  root = "";
});
function fixture() {
  root = mkdtempSync(join(tmpdir(), "zjmf-spa-publish-"));
  const project = join(root, "resources/client");
  mkdirSync(join(project, "tools"), { recursive: true });
  mkdirSync(join(project, "dist/assets"), { recursive: true });
  copyFileSync(
    resolve("tools/publish.mjs"),
    join(project, "tools/publish.mjs"),
  );
  execFileSync("git", ["init", "-q"], { cwd: root });
  execFileSync(
    "git",
    [
      "-c",
      "user.name=Fixture",
      "-c",
      "user.email=fixture@example.invalid",
      "commit",
      "--allow-empty",
      "-qm",
      "fixture",
    ],
    { cwd: root },
  );
  return {
    project,
    run: (command = "publish") =>
      execFileSync(process.execPath, ["tools/publish.mjs", command], {
        cwd: project,
        stdio: "pipe",
      }),
  };
}
function build(project: string, name: string) {
  writeFileSync(
    join(project, "dist/assets", `${name}.js`),
    `console.info(${JSON.stringify(name)})`,
  );
  writeFileSync(
    join(project, "dist/index.html"),
    `<!doctype html><html><body><div id="app"></div><script type="module" src="/client/assets/${name}.js"></script></body></html>`,
  );
}
it("publishes hashes before entry replacement and rolls back with old tabs still supported", () => {
  const { project, run } = fixture();
  build(project, "first");
  run();
  const first = readFileSync(join(root, "public/client/index.html"), "utf8");
  build(project, "second");
  run();
  expect(
    readFileSync(join(root, "public/client/index.html"), "utf8"),
  ).toContain("second.js");
  expect(existsSync(join(root, "public/client/assets/first.js"))).toBe(true);
  expect(existsSync(join(root, "storage/backups/client-spa/latest.json"))).toBe(
    true,
  );
  run("rollback");
  expect(readFileSync(join(root, "public/client/index.html"), "utf8")).toBe(
    first,
  );
  expect(existsSync(join(root, "public/client/assets/second.js"))).toBe(true);
  expect(existsSync(join(root, "public/client/.index.next"))).toBe(false);
});
it("leaves the existing release intact if the new entry references a missing asset", () => {
  const { project, run } = fixture();
  build(project, "good");
  run();
  const original = readFileSync(join(root, "public/client/index.html"), "utf8");
  writeFileSync(
    join(project, "dist/index.html"),
    '<html><body><div id="app"></div><script type="module" src="/client/assets/missing.js"></script></body></html>',
  );
  expect(() => run()).toThrow();
  expect(readFileSync(join(root, "public/client/index.html"), "utf8")).toBe(
    original,
  );
});
