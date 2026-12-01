/** Isolated display contracts; the PHP matrix verifies how these flags are derived. */
export function serviceDetailFixture(kind = "dcimcloud", id = 41) {
  return {
    host: {
      id,
      type:
        kind === "bms"
          ? "dcim"
          : kind === "general"
            ? "other"
            : kind === "dedicated"
              ? "server"
              : kind,
      product_name: `${kind} 产品`,
      domain: `service-${id}`,
      dedicatedip: "192.0.2.41",
      assignedips: [],
      domainstatus: "Active",
      password: "synthetic-password",
      username: "root",
      remark: "原备注",
      amount: "100.00",
      billingcycle: "monthly",
      nextduedate: 1800000000,
      regdate: 1795000000,
      initiative_renew: 0,
      config_option: [{ key: "CPU", value: "2 核" }],
      custom_field: [],
    },
    presentation: {
      kind,
      label: `${kind} 服务`,
      module_candidate: kind !== "ssl",
      downloads: false,
      usage: ["dcim", "dcimcloud"].includes(kind),
      addons: ["dcim", "dcimcloud"].includes(kind),
      nat: false,
      actions: {
        renew: true,
        upgrade_configuration: true,
        upgrade_product: false,
        cancel: true,
        auto_renew: true,
        transfer: true,
      },
      main: [] as { name: string; value: string }[],
    },
  };
}
export function servicePanelFixture() {
  return {
    controls: [] as {
      type?: string;
      function: string;
      name: string;
      desc?: string;
    }[],
    console: [] as {
      type?: string;
      function: string;
      name: string;
      desc?: string;
    }[],
    areas: [] as {
      key: string;
      name: string;
      renderer: "cloud" | "readonly";
    }[],
    charts: [] as { type: string; title: string; select?: unknown[] }[],
    chart_available: false,
    power: false,
    main: [] as { name: string; value: string }[],
  };
}
