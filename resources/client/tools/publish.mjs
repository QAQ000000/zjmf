import {
  existsSync,
  mkdirSync,
  readFileSync,
  writeFileSync,
  readdirSync,
  statSync,
  copyFileSync,
  cpSync,
  renameSync,
} from "node:fs";
import { createHash } from "node:crypto";
import { fileURLToPath } from "node:url";
import { dirname, resolve, relative, join } from "node:path";
import { execFileSync } from "node:child_process";

const project = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const repo = resolve(project, "../..");
const target = join(repo, "public/client");
const backups = join(repo, "storage/backups/client-spa");

function files(root, prefix = "") {
  return readdirSync(join(root, prefix))
    .flatMap((name) => {
      const path = join(prefix, name);
      return statSync(join(root, path)).isDirectory()
        ? files(root, path)
        : [path];
    })
    .sort();
}
const hash = (path) =>
  createHash("sha256").update(readFileSync(path)).digest("hex");
function validate(root) {
  const index = readFileSync(join(root, "index.html"), "utf8");
  if (
    !index.includes('id="app"') ||
    !/type="module"[^>]*src="\/client\/assets\//.test(index)
  )
    throw new Error("Not a built client SPA");
  const assets = files(root);
  for (const match of index.matchAll(
    /(?:src|href)="(\/client\/assets\/[^"?#]+)"/g,
  )) {
    if (!existsSync(join(root, match[1].slice("/client/".length))))
      throw new Error(`Missing entry asset: ${match[1]}`);
  }
  if (
    assets.some(
      (path) =>
        path.endsWith(".map") || path.endsWith(".ts") || path.endsWith(".vue"),
    )
  )
    throw new Error("Unexpected source/debug output");
  return Object.fromEntries(
    assets
      .filter((path) => path !== "release.json")
      .map((path) => [path, hash(join(root, path))]),
  );
}
function copyRelease(source) {
  const fingerprints = validate(source);
  mkdirSync(target, { recursive: true });
  // Publish hashed resources before changing the entry. Keep old hashes for already open browser tabs.
  for (const path of Object.keys(fingerprints).filter(
    (path) => path !== "index.html",
  )) {
    const to = join(target, path);
    mkdirSync(dirname(to), { recursive: true });
    copyFileSync(join(source, path), to);
  }
  if (existsSync(join(source, "release.json")))
    copyFileSync(join(source, "release.json"), join(target, "release.json"));
  copyFileSync(join(source, "index.html"), join(target, ".index.next"));
  renameSync(join(target, ".index.next"), join(target, "index.html"));
  for (const [path, sha] of Object.entries(fingerprints))
    if (hash(join(target, path)) !== sha)
      throw new Error(`Hash mismatch: ${path}`);
}

function sourceRevision() {
  const changes = execFileSync(
    "git",
    [
      "-c",
      "core.filemode=false",
      "status",
      "--porcelain=v1",
      "--untracked-files=all",
      "--",
      relative(repo, project),
    ],
    { cwd: repo, encoding: "utf8" },
  ).trim();
  if (changes)
    throw new Error(
      "Client source has uncommitted changes. Commit resources/client before publishing so release.json identifies the published source revision.\n" +
        changes,
    );

  return execFileSync("git", ["rev-parse", "HEAD"], {
    cwd: repo,
    encoding: "utf8",
  }).trim();
}

const command = process.argv[2];
if (command === "publish") {
  // Check source provenance before writing release metadata, backups or public assets.
  const revision = sourceRevision();
  const source = join(project, "dist");
  const fingerprints = validate(source);
  writeFileSync(
    join(source, "release.json"),
    JSON.stringify(
      { revision, built_at: new Date().toISOString(), files: fingerprints },
      null,
      2,
    ) + "\n",
  );
  if (existsSync(join(target, "index.html"))) {
    mkdirSync(backups, { recursive: true });
    const snapshot = join(
      backups,
      new Date().toISOString().replace(/[:.]/g, "-"),
    );
    cpSync(target, snapshot, { recursive: true });
    writeFileSync(
      join(backups, "latest.json"),
      JSON.stringify({ snapshot: relative(backups, snapshot) }) + "\n",
    );
  }
  copyRelease(source);
  console.log(
    `Published ${Object.keys(fingerprints).length} files to public/client; revision ${revision.slice(0, 12)}`,
  );
} else if (command === "rollback") {
  const { snapshot } = JSON.parse(
    readFileSync(join(backups, "latest.json"), "utf8"),
  );
  const source = resolve(backups, snapshot);
  if (!source.startsWith(backups + "/") || source === backups)
    throw new Error("Invalid snapshot");
  copyRelease(source);
  console.log(`Restored ${snapshot}`);
} else {
  throw new Error("Usage: node tools/publish.mjs publish|rollback");
}
