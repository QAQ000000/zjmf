export interface ServiceHost {
  id: number;
  type: string;
  product_name?: string;
  productname?: string;
  name?: string;
  domain: string;
  dedicatedip: string;
  assignedips: string[];
  domainstatus: string;
  password: string;
  username: string;
  port?: string | number;
  os?: string;
  remark: string;
  amount: string;
  billingcycle: string;
  nextduedate: number;
  regdate: number;
  initiative_renew: number;
  bwlimit?: number;
  bwusage?: number;
  suspend_reason?: string;
  config_option: { key: string; value: unknown }[];
  custom_field: { name: string; value: unknown }[];
}

export interface ServicePresentation {
  kind:
    | "general"
    | "dedicated"
    | "cloud"
    | "dcimcloud"
    | "dcim"
    | "bms"
    | "software"
    | "ssl";
  label: string;
  module_candidate: boolean;
  downloads: boolean;
  usage: boolean;
  addons: boolean;
  nat: boolean;
  auto_renew_visible?: boolean;
  actions: {
    renew: boolean;
    upgrade_configuration: boolean;
    upgrade_product: boolean;
    cancel: boolean;
    auto_renew: boolean;
    transfer: boolean;
  };
  main: { name: string; value: string }[];
}

export interface ServiceDetail {
  host: ServiceHost;
  presentation: ServicePresentation;
}

export interface ServiceControl {
  type: string;
  function: string;
  name: string;
  desc?: string;
  supported?: boolean;
}

export interface ServicePanel {
  controls: ServiceControl[];
  console: ServiceControl[];
  areas: { key: string; name: string; renderer: "cloud" | "readonly" }[];
  charts: {
    type: string;
    title: string;
    select?: { name: string; value: string }[];
    switch_id?: string | number;
    port_name?: string;
  }[];
  chart_available: boolean;
  power: boolean;
  nat?: boolean;
  usage?: boolean;
  addons?: boolean;
  main: { name: string; value: string }[];
}

export const moduleActions = new Set([
  "on",
  "off",
  "reboot",
  "hard_off",
  "hard_reboot",
  "vnc",
  "kvm",
  "ikvm",
  "bmc",
  "rescue",
]);

export function panelHasControls(panel: ServicePanel | null): boolean {
  return Boolean(
    panel && (panel.power || panel.controls.length || panel.console.length),
  );
}

/** The existing chart/cloud panels accept the original discovery format. */
export function panelCapabilities(panel: ServicePanel | null) {
  if (!panel) return [];
  return [
    ...panel.controls,
    ...panel.console,
    ...panel.areas.map((area) => ({
      type: "custom",
      function: area.key,
      name: area.name,
    })),
    ...(panel.chart_available
      ? [
          {
            type: "default",
            function: "module_chart",
            name: "资源监控",
            select: panel.charts,
          },
        ]
      : []),
    ...(panel.power
      ? [{ type: "default", function: "status", name: "电源状态" }]
      : []),
  ];
}

export const powerLabels: Record<string, string> = {
  on: "运行中",
  off: "已关机",
  unknown: "未知",
  process: "处理中",
  waiting: "等待开机",
  suspend: "已暂停",
  wait_reboot: "等待重启",
  wait: "等待处理",
  cold_migrate: "冷迁移中",
  hot_migrate: "热迁移中",
};

export const processingPowerStates = new Set([
  "process",
  "waiting",
  "wait_reboot",
  "wait",
  "cold_migrate",
  "hot_migrate",
]);
