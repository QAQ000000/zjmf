export interface ReinstallTask {
  progress?: unknown;
  task_type?: number | string;
  windows_finish?: boolean;
  step?: string;
  reinstall_msg?: string;
  error_msg?: string;
  disk_check?: unknown;
  disk_info?: unknown;
  last_result?: { act?: string; status?: number | string; msg?: string };
}
export const reinstallPolling = { interval: 3000, maximum: 100 };
export function reinstallProgress(value: unknown): number {
  return typeof value === "number" || typeof value === "string"
    ? Math.min(100, Math.max(0, Number.parseFloat(String(value)) || 0))
    : 0;
}
export function partitionInput(text: string): unknown {
  if (!text.trim()) throw new Error("请填写设备要求的分区参数");
  let value: unknown;
  try {
    value = JSON.parse(text);
  } catch {
    throw new Error("分区参数必须为有效 JSON；文本分区名称请使用双引号");
  }
  if (
    value === null ||
    value === "" ||
    typeof value === "boolean" ||
    (Array.isArray(value) && value.length === 0)
  )
    throw new Error("分区参数不能为空");
  return value;
}

export function reinstallBody(input: {
  osId: number;
  password: string;
  port: number;
  formatData: boolean;
  partType: number;
  disk: number;
  action: number;
  mcon: string;
  checkDiskSize: boolean;
}) {
  return {
    os_id: input.osId,
    password: input.password,
    port: input.port,
    confirm: 1,
    format_data_disk: input.formatData ? 1 : 0,
    dcim: {
      password: input.password,
      port: input.port,
      action: input.action,
      part_type: input.partType,
      disk: input.disk,
      mcon: input.mcon,
      check_disk_size: input.checkDiskSize ? 1 : 0,
      confirm: 1,
      format_data_disk: input.formatData ? 1 : 0,
    },
  };
}
