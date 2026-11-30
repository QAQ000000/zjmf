// @vitest-environment node
import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";

function files(path: string): string[] {
  return readdirSync(path, { withFileTypes: true }).flatMap((entry) =>
    entry.isDirectory()
      ? files(join(path, entry.name))
      : [join(path, entry.name)],
  );
}
describe("light theme design contract", () => {
  it("keeps all component color values in the semantic token table", () => {
    const violations = files("src")
      .filter(
        (path) => /\.(css|vue)$/.test(path) && !path.endsWith("tokens.css"),
      )
      .flatMap((path) => {
        const code = readFileSync(path, "utf8");
        return /#[\da-f]{3,8}\b|\brgba?\(/i.test(code) ? [path] : [];
      });
    expect(violations).toEqual([]);
  });
  it("defines every shared CSS variable and leaves dark skin unimplemented", () => {
    const source = files("src")
      .filter((path) => /\.(css|vue)$/.test(path))
      .map((path) => readFileSync(path, "utf8"))
      .join("\n");
    const defined = new Set(
      [...source.matchAll(/(--[\w-]+)\s*:/g)].map((match) => match[1]),
    );
    const used = [...source.matchAll(/var\((--[\w-]+)/g)].map(
      (match) => match[1],
    );
    expect([...new Set(used.filter((name) => !defined.has(name)))]).toEqual([]);
    const tokens = readFileSync("src/styles/tokens.css", "utf8");
    expect(tokens).toMatch(/data-theme=['"]light['"]/);
    expect(tokens).not.toMatch(/data-theme=['"]dark['"]/);
  });
});
