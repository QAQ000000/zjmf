// @vitest-environment node
import { afterEach, expect, it } from "vitest";
import {
  chmodSync,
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
  mkdirSync(join(project, "src"), { recursive: true });
  copyFileSync(
    resolve("tools/publish.mjs"),
    join(project, "tools/publish.mjs"),
  );
  execFileSync("git", ["init", "-q"], { cwd: root });
  writeFileSync(
    join(root, ".gitignore"),
    "resources/client/dist/\nresources/client/node_modules/\n",
  );
  writeFileSync(join(project, "src/App.vue"), "<template>Fixture</template>\n");
  writeFileSync(join(root, "README.md"), "Unrelated project source\n");
  execFileSync("git", ["add", "."], { cwd: root });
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

it.each(["unstaged", "staged", "untracked", "deleted"])(
  "rejects %s client source before changing metadata, backups or the live release",
  (state) => {
    const { project, run } = fixture();
    build(project, "first");
    run();
    const previousEntry = readFileSync(
      join(root, "public/client/index.html"),
      "utf8",
    );
    const previousMetadata = readFileSync(
      join(project, "dist/release.json"),
      "utf8",
    );
    build(project, "candidate");
    const source = join(project, "src/App.vue");
    if (state === "deleted") rmSync(source);
    else if (state === "untracked")
      writeFileSync(
        join(project, "src/Uncommitted.vue"),
        "<template>New</template>\n",
      );
    else {
      writeFileSync(source, "<template>Uncommitted change</template>\n");
      if (state === "staged")
        execFileSync("git", ["add", "resources/client/src/App.vue"], {
          cwd: root,
        });
    }
    let failure: unknown;
    try {
      run();
    } catch (error) {
      failure = error;
    }
    expect(String((failure as { stderr?: Buffer })?.stderr)).toContain(
      "Commit resources/client before publishing",
    );
    expect(readFileSync(join(project, "dist/release.json"), "utf8")).toBe(
      previousMetadata,
    );
    expect(readFileSync(join(root, "public/client/index.html"), "utf8")).toBe(
      previousEntry,
    );
    expect(existsSync(join(root, "public/client/assets/candidate.js"))).toBe(
      false,
    );
    expect(existsSync(join(root, "public/client/.index.next"))).toBe(false);
    expect(existsSync(join(root, "storage/backups/client-spa"))).toBe(false);
  },
);

it("allows unrelated changes, output and file modes while recording the exact clean source revision", () => {
  const { project, run } = fixture();
  execFileSync("git", ["config", "core.filemode", "true"], { cwd: root });
  chmodSync(join(project, "src/App.vue"), 0o755);
  writeFileSync(join(root, "README.md"), "Unrelated working change\n");
  execFileSync("git", ["add", "README.md"], { cwd: root });
  writeFileSync(join(root, ".env"), "DEPLOYMENT_ONLY=fixture\n");
  mkdirSync(join(root, "public/client/assets"), { recursive: true });
  writeFileSync(
    join(root, "public/client/assets/existing.js"),
    "/* Existing output */",
  );
  mkdirSync(join(project, "node_modules"), { recursive: true });
  writeFileSync(
    join(project, "node_modules/ignored.js"),
    "/* Ignored dependency */",
  );
  build(project, "clean");
  run();
  const revision = execFileSync("git", ["rev-parse", "HEAD"], {
    cwd: root,
    encoding: "utf8",
  }).trim();
  const release = JSON.parse(
    readFileSync(join(root, "public/client/release.json"), "utf8"),
  );
  expect(release.revision).toBe(revision);
  expect(release.revision).toMatch(/^[a-f0-9]{40}$/);
  expect(release.files).toHaveProperty("assets/clean.js");
  expect(
    readFileSync(join(root, "public/client/index.html"), "utf8"),
  ).toContain("clean.js");
  expect(existsSync(join(root, "public/client/assets/existing.js"))).toBe(true);
});
