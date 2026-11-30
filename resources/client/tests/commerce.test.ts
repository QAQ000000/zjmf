import { describe, expect, it } from "vitest";
import {
  allowedChoices,
  checkoutPayload,
  LatestRequest,
  optionChoices,
} from "../src/modules/commerce/safety";
import type { Cart, ConfigOption, ConfigRule } from "../src/api/commerce";

const cart = {
  items: [{ position: 0 }, { position: 3 }],
  revision: "a".repeat(64),
} as Cart;

describe("cart checkout selection", () => {
  it("always sends a fresh explicit selection and never drops the empty positions key", () => {
    expect(checkoutPayload(cart, true, "alipay", "note")).toEqual({
      positions: [0, 3],
      revision: cart.revision,
      payment: "alipay",
      notes: "note",
      terms: true,
    });
    expect(() =>
      checkoutPayload({ ...cart, items: [] }, true, "", ""),
    ).toThrow();
    expect(() => checkoutPayload(null, true, "", "")).toThrow();
  });
  it("rejects missing revisions, stale duplicate positions and unaccepted terms", () => {
    expect(() =>
      checkoutPayload({ ...cart, revision: "" }, true, "", ""),
    ).toThrow();
    expect(() =>
      checkoutPayload(
        { ...cart, items: [{ position: 1 }, { position: 1 }] } as Cart,
        true,
        "",
        "",
      ),
    ).toThrow();
    expect(() => checkoutPayload(cart, false, "", "")).toThrow("服务条款");
  });
});

describe("live server quote ordering", () => {
  it("ignores a slow previous quote even if its transport cannot be aborted", async () => {
    const task = new LatestRequest();
    let resolveOld!: (value: string) => void;
    const displayed: string[] = [];
    const old = task.run(
      () =>
        new Promise<string>((resolve) => {
          resolveOld = resolve;
        }),
      (value) => displayed.push(value),
    );
    await task.run(
      async () => "current",
      (value) => displayed.push(value),
    );
    resolveOld("stale");
    await old;
    expect(displayed).toEqual(["current"]);
  });
  it("invalidates in-flight work when the product or route changes", async () => {
    const task = new LatestRequest();
    let resolve!: (value: string) => void;
    const displayed: string[] = [];
    const old = task.run(
      () =>
        new Promise<string>((callback) => {
          resolve = callback;
        }),
      (value) => displayed.push(value),
    );
    task.invalidate();
    resolve("old product");
    await old;
    expect(displayed).toEqual([]);
  });
});

describe("configuration choices", () => {
  it("keeps OS versions and region suboptions as real suboption IDs", () => {
    const option = {
      id: 10,
      option_name: "OS",
      option_type: 5,
      sub: {
        Ubuntu: {
          option_name: "Ubuntu",
          child: [
            { id: 100, version: "22.04" },
            { id: 101, version: "24.04" },
          ],
        },
      },
    } as ConfigOption;
    expect(optionChoices(option)).toEqual([
      { id: 100, label: "Ubuntu · 22.04" },
      { id: 101, label: "Ubuntu · 24.04" },
    ]);
  });
  it("filters dependent levels and applies conditional allow/exclude choices", () => {
    const parent = { id: 10, option_type: 20 } as ConfigOption;
    const option = {
      id: 11,
      option_name: "Region",
      option_type: 20,
      linkage_pid: 10,
      sub_parents: { 101: 100, 102: 100, 103: 200 },
      sub: [
        { id: 101, option_name: "a" },
        { id: 102, option_name: "b" },
        { id: 103, option_name: "c" },
      ],
    } as ConfigOption;
    const rules = [
      {
        id: 1,
        config_id: 10,
        relation_id: 0,
        type: "condition",
        relation: "seq",
        sub_id: { 100: {} },
      },
      {
        id: 2,
        config_id: 11,
        relation_id: 1,
        type: "result",
        relation: "sneq",
        sub_id: { 102: {} },
      },
    ] as ConfigRule[];
    expect(
      allowedChoices(option, [parent, option], rules, { 10: 100 }),
    ).toEqual([{ id: 101, label: "a" }]);
    expect(
      allowedChoices(option, [parent, option], rules, { 10: 200 }),
    ).toEqual([{ id: 103, label: "c" }]);
  });
});
