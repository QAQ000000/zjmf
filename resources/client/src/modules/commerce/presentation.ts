import type { ConfigOption, PasswordRules, SubOption } from "@/api/commerce";

export function optionFamilies(option: ConfigOption) {
  return Object.entries(option.sub ?? {}).map(([key, row]) => ({
    key,
    label: String(row.option_name || key),
    children: Object.values(row.child ?? {}),
  }));
}
export function regionChoices(option: ConfigOption) {
  return Object.values(option.sub ?? {}).flatMap((row) => {
    const areas = Array.isArray(row.area) ? (row.area as SubOption[]) : [row];
    const code = String(row.country_code ?? "").toUpperCase();
    const flag = /^[A-Z]{2}$/.test(code)
      ? String.fromCodePoint(
          ...Array.from(code, (c) => 127397 + c.charCodeAt(0)),
        )
      : "";
    return areas.map((area) => ({
      id: Number(area.id),
      flag,
      label: `${row.option_name ?? ""}${area.area_zh ?? (typeof area.area === "string" ? area.area : "")}`,
    }));
  });
}
export function quantityRanges(
  option: ConfigOption,
): { min: number; max: number }[] {
  const rows = Object.values(option.sub ?? {}).filter(
    (row) => row.qty_minimum !== undefined && row.qty_maximum !== undefined,
  );
  return rows.length
    ? rows.map((row) => ({
        min: Number(row.qty_minimum),
        max: Number(row.qty_maximum),
      }))
    : [
        {
          min: Number(option.qty_minimum ?? 0),
          max: Number(option.qty_maximum ?? 100),
        },
      ];
}
export function quantityError(option: ConfigOption, value: unknown): string {
  const number = Number(value),
    step = Math.max(1, Number(option.qty_stage) || 1);
  if (!Number.isInteger(number)) return "请输入整数";
  if (number % step !== 0) return `请按 ${step} 的倍数选择`;
  if (
    !quantityRanges(option).some(
      (range) => number >= range.min && number <= range.max,
    )
  )
    return "此数量不在可选区间内";
  return "";
}
export function passwordPolicy(rules?: PasswordRules): string {
  if (!rules) return "密码长度为 6–20 位";
  const classes = [
    rules.upper && "大写字母",
    rules.lower && "小写字母",
    rules.number && "数字",
    rules.special && "特殊字符（不含 ^ %）",
  ].filter(Boolean);
  return `6–20 位，由${classes.join("、") || "字母和数字"}组成`;
}
export function passwordError(value: string, rules?: PasswordRules): string {
  if (value.length < 6 || value.length > 20) return "密码长度应为 6–20 位";
  if (!rules) return "";
  const tests: [boolean, RegExp][] = [
    [rules.upper, /[A-Z]/],
    [rules.lower, /[a-z]/],
    [rules.number, /[0-9]/],
    [rules.special, /[^A-Za-z0-9]/],
  ];
  return tests.some(
    ([required, pattern]) => pattern.test(value) !== required,
  ) || /[\^%]/.test(value)
    ? passwordPolicy(rules)
    : "";
}
export function generatePassword(rules?: PasswordRules): string {
  const policy = rules ?? {
    length: 12,
    upper: true,
    lower: true,
    number: true,
    special: false,
  };
  const groups = [
    policy.upper && "ABCDEFGHIJKLMNOPQRSTUVWXYZ",
    policy.lower && "abcdefghijklmnopqrstuvwxyz",
    policy.number && "0123456789",
    policy.special && "~@#$&*(){}[]|",
  ].filter((value): value is string => Boolean(value));
  if (!groups.length) groups.push("abcdefghijklmnopqrstuvwxyz0123456789");
  const length = Math.max(6, Math.min(20, policy.length || 12));
  const random = (max: number) => {
    const limit = Math.floor(0x100000000 / max) * max;
    let value: number;
    do {
      value = crypto.getRandomValues(new Uint32Array(1))[0]!;
    } while (value >= limit);
    return value % max;
  };
  const pool = groups.join("");
  const chars = groups.map((group) => group[random(group.length)]!);
  while (chars.length < length) chars.push(pool[random(pool.length)]!);
  for (let i = chars.length - 1; i > 0; i--) {
    const j = random(i + 1);
    [chars[i], chars[j]] = [chars[j]!, chars[i]!];
  }
  return chars.join("");
}
export function gatewayImage(value?: string): string | undefined {
  // Existing gateway icons are server-generated image data, never executable SVG/HTML URLs.
  // Legacy `author_url` values contain raw CRLF inside the base64 payload, so validate the
  // whitespace-stripped form but return the original string the server supplied.
  if (!value) return undefined;
  const compact = value.replace(/\s+/g, "");
  if (!/^data:image\/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=]+$/.test(compact))
    return undefined;

  return value;
}
