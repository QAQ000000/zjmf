import { describe, expect, it } from "vitest";
import { gatewayImage } from "../src/modules/commerce/presentation";
import { enumLabel } from "../src/utils/format";

// The legacy gateway icons ship as base64 with hard CRLF line breaks inside the
// payload; the strict single-line check used to drop every icon on the cart.
const crlfIcon =
  "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAFkAAAAeCAYAAABHVrJ7\r\nAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJ\r\nbWFnZVJlYWR5ccllPAAAAyZpVFh0WE1M\r\n";

describe("gatewayImage", () => {
  it("keeps a wrapped base64 icon so the payment tiles still show their logos", () => {
    expect(gatewayImage(crlfIcon)).toBe(crlfIcon);
  });
  it("rejects non-image data and external URLs", () => {
    expect(gatewayImage("data:text/html;base64,PHNjcmlwdD4=")).toBeUndefined();
    expect(gatewayImage("https://example.test/pay.png")).toBeUndefined();
    expect(gatewayImage("")).toBeUndefined();
    expect(gatewayImage(undefined)).toBeUndefined();
  });
});

describe("enumLabel", () => {
  const labels = { product: "产品", monthly: "月付" };
  it("maps server labels and falls back to the raw value", () => {
    expect(enumLabel(labels, "product")).toBe("产品");
    expect(enumLabel(labels, "unknown")).toBe("unknown");
    expect(enumLabel(undefined, "monthly")).toBe("monthly");
    expect(enumLabel(labels, null)).toBe("");
  });
});
