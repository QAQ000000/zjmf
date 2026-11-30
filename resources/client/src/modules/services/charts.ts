export interface ChartPoint {
  time: string;
  value: number;
}
export interface ChartSeries {
  name: string;
  points: ChartPoint[];
}
export interface ChartData {
  unit?: string;
  chart_type?: string;
  label?: unknown;
  list?: unknown;
}
export function normalizeSeries(data: ChartData): ChartSeries[] {
  const labels = Array.isArray(data.label) ? data.label : [];
  if (!Array.isArray(data.list)) return [];
  return data.list.map((entries, index) => ({
    name:
      typeof labels[index] === "string" ? labels[index] : `数据 ${index + 1}`,
    points: Array.isArray(entries)
      ? entries.flatMap((entry) => {
          if (!entry || typeof entry !== "object" || Array.isArray(entry))
            return [];
          const value = (entry as Record<string, unknown>).value,
            time = (entry as Record<string, unknown>).time;
          if (
            (typeof value !== "number" && typeof value !== "string") ||
            (typeof value === "string" && value.trim() === "") ||
            !Number.isFinite(Number(value)) ||
            (typeof time !== "string" && typeof time !== "number") ||
            (typeof time === "number" && !Number.isFinite(time))
          )
            return [];
          return [{ time: String(time), value: Number(value) }];
        })
      : [],
  }));
}
export function chartGeometry(series: ChartSeries[]) {
  const values = series.flatMap((line) =>
    line.points.map((point) => point.value),
  );
  const minimum = Math.min(0, ...values),
    maximum = Math.max(1, ...values);
  const width = 800,
    height = 260,
    left = 55,
    right = 18,
    top = 20,
    bottom = 35;
  const x = (index: number, length: number) =>
    left + (width - left - right) * (length <= 1 ? 0.5 : index / (length - 1));
  const y = (value: number) =>
    top + ((height - top - bottom) * (maximum - value)) / (maximum - minimum);
  return { width, height, minimum, maximum, left, right, top, bottom, x, y };
}
export function localDateTime(time: number) {
  const date = new Date(time);
  return new Date(time - date.getTimezoneOffset() * 60000)
    .toISOString()
    .slice(0, 16);
}

export function dedicatedChart(data: {
  unit?: string;
  traffic?: { type?: string; time?: string | number; value?: unknown }[];
}): ChartData {
  const rows = Array.isArray(data.traffic) ? data.traffic : [];
  return {
    unit: data.unit,
    chart_type: "line",
    label: ["进流量", "出流量"],
    list: ["in", "out"].map((type) =>
      rows
        .filter((row) => row && row.type === type)
        .map((row) => ({
          time:
            typeof row.time === "number"
              ? new Date(row.time).toLocaleString()
              : row.time,
          value: row.value,
        })),
    ),
  };
}
