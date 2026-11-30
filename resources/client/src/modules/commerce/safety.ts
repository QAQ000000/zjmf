import type { Cart, ConfigOption, Currency, SubOption } from "@/api/commerce";

export function money(value: unknown, currency?: Currency): string {
  const amount =
    typeof value === "number" || typeof value === "string"
      ? Number(value)
      : NaN;
  return Number.isFinite(amount)
    ? `${currency?.prefix ?? ""}${amount.toFixed(2)}${currency?.suffix ?? ""}`
    : "价格未配置";
}
export function checkoutPayload(
  cart: Cart | null,
  terms: boolean,
  payment: string,
  notes: string,
) {
  if (!cart || !cart.items.length || !/^[a-f0-9]{64}$/.test(cart.revision))
    throw new Error("请刷新购物车并重新确认商品");
  const positions = cart.items.map((item) => item.position);
  if (
    positions.some((position) => !Number.isInteger(position) || position < 0) ||
    new Set(positions).size !== positions.length
  )
    throw new Error("购物车位置已变化，请刷新");
  if (!terms) throw new Error("请先阅读并同意服务条款");
  return { positions, revision: cart.revision, payment, notes, terms: true };
}
export function isQuantity(option: ConfigOption): boolean {
  return [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(
    Number(option.option_type),
  );
}
export function optionChoices(
  option: ConfigOption,
): { id: number; label: string }[] {
  const rows = Object.values(option.sub ?? {});
  const choices: { id: number; label: string }[] = [];
  function append(row: SubOption, prefix = "") {
    if (row.child)
      Object.values(row.child).forEach((child) =>
        append(child, String(row.option_name ?? "")),
      );
    else if (Array.isArray(row.area))
      (row.area as SubOption[]).forEach((child) =>
        append(child, String(row.option_name ?? "")),
      );
    else if (typeof row.id === "number" || typeof row.id === "string")
      choices.push({
        id: Number(row.id),
        label: [
          prefix,
          row.version ?? row.area ?? row.option_name ?? row.show_pricing ?? "",
        ]
          .filter(Boolean)
          .join(" · "),
      });
  }
  rows.forEach((row) => append(row));
  return choices;
}
/** Only the latest configuration request may replace the visible server quote. */
export class LatestRequest {
  private version = 0;
  private controller: AbortController | null = null;
  invalidate() {
    this.version++;
    this.controller?.abort();
    this.controller = null;
  }
  async run<T>(
    operation: (signal: AbortSignal) => Promise<T>,
    apply: (result: T) => void,
  ): Promise<void> {
    this.invalidate();
    const version = this.version;
    const controller = new AbortController();
    this.controller = controller;
    try {
      const result = await operation(controller.signal);
      if (version === this.version) apply(result);
    } catch (error) {
      if (version === this.version && !controller.signal.aborted) throw error;
    }
  }
}

export function activeRuleResults(
  options: ConfigOption[],
  rules: import("@/api/commerce").ConfigRule[],
  values: Record<string, string | number>,
) {
  const active = rules
    .filter((rule) => {
      if (rule.type !== "condition") return false;
      const option = options.find((item) => item.id === Number(rule.config_id));
      if (!option || values[option.id] === undefined) return false;
      const value = values[option.id];
      const match = Object.entries(rule.sub_id).some(([id, range]) =>
        isQuantity(option)
          ? Number(value) >= Number(range.qty_minimum ?? 0) &&
            Number(value) <= Number(range.qty_maximum ?? Infinity)
          : String(value) === id,
      );
      return rule.relation === "sneq" ? !match : match;
    })
    .map((rule) => Number(rule.id));
  return rules.filter(
    (rule) =>
      rule.type === "result" && active.includes(Number(rule.relation_id)),
  );
}

export function allowedChoices(
  option: ConfigOption,
  options: ConfigOption[],
  rules: import("@/api/commerce").ConfigRule[],
  values: Record<string, string | number>,
) {
  let choices = optionChoices(option);
  if (Number(option.option_type) === 20 && Number(option.linkage_pid)) {
    const parent = values[Number(option.linkage_pid)];
    choices = choices.filter(
      (choice) => String(option.sub_parents?.[choice.id]) === String(parent),
    );
  }
  const results = activeRuleResults(options, rules, values).filter(
    (rule) => Number(rule.config_id) === Number(option.id),
  );
  const allow = results
    .filter((rule) => rule.relation === "seq")
    .flatMap((rule) => Object.keys(rule.sub_id));
  const deny = results
    .filter((rule) => rule.relation === "sneq")
    .flatMap((rule) => Object.keys(rule.sub_id));
  return choices.filter(
    (choice) =>
      (!allow.length || allow.includes(String(choice.id))) &&
      !deny.includes(String(choice.id)),
  );
}
