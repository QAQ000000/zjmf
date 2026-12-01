<script setup lang="ts">
import {
  computed,
  defineAsyncComponent,
  h,
  onBeforeUnmount,
  ref,
  watch,
} from "vue";
import { useRoute, useRouter } from "vue-router";
import {
  ArrowLeft,
  Copy,
  Eye,
  EyeOff,
  LoaderCircle,
  RotateCw,
} from "@lucide/vue";
import { request, ApiError, errorMessage } from "@/api/http";
import { useServiceDetail } from "@/composables/useServiceDetail";
import { confirmAction } from "@/composables/useOverlay";
import { useAuthStore } from "@/stores/auth";
import {
  moduleActions,
  panelCapabilities,
  panelHasControls,
  powerLabels,
  processingPowerStates,
} from "@/modules/services/presentation";
import type { ServiceControl } from "@/modules/services/presentation";
import { consoleLaunch } from "@/modules/services/console";
import type { ConsoleLink } from "@/modules/services/console";
import ServiceSummary from "@/components/services/ServiceSummary.vue";
import ServiceOverview from "@/components/services/ServiceOverview.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
import HostCategories from "@/components/HostCategories.vue";
import VerificationDialog from "@/components/VerificationDialog.vue";
import UiDialog from "@/components/UiDialog.vue";

const panelLoader = {
  render: () =>
    h("div", { class: "service-panel-loading", role: "status" }, [
      h("span", { class: "ui-spinner" }),
      "正在加载面板…",
    ]),
};
const CloudPanel = defineAsyncComponent({
  loader: () => import("./CloudPanelPage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});
const ChartsPanel = defineAsyncComponent({
  loader: () => import("./ServiceChartsPage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});
const OperationPanel = defineAsyncComponent({
  loader: () => import("./ServiceOperationPage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});
const LifecyclePanel = defineAsyncComponent({
  loader: () => import("./ServiceLifecyclePage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});
const SslPanel = defineAsyncComponent({
  loader: () => import("./SslPage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});
const CustomPanel = defineAsyncComponent({
  loader: () => import("./CustomPanelPage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});
const AddOnsPanel = defineAsyncComponent({
  loader: () => import("./AddOnsPage.vue"),
  loadingComponent: panelLoader,
  delay: 0,
});

const route = useRoute(),
  router = useRouter(),
  auth = useAuthStore();
const id = computed(() => String(route.params.id));
const {
  data,
  loading,
  error,
  reload,
  panel,
  panelLoading,
  panelError,
  loadPanel,
  power,
  powerDescription,
  powerLoading,
  powerError,
  powerStatus,
  refreshPowerAfterAction,
} = useServiceDetail(id);
const host = computed(() => data.value?.host);
const presentation = computed(() => data.value?.presentation);
const kind = computed(() => presentation.value?.kind ?? "general");
const title = computed(
  () =>
    host.value?.product_name ||
    host.value?.productname ||
    host.value?.name ||
    "服务详情",
);
const actions = computed(() => presentation.value?.actions);
const capabilities = computed(() => panelCapabilities(panel.value));
const powerLabel = computed(() => powerLabels[power.value] ?? "未知");
const mainFields = computed(() =>
  panel.value?.main?.length
    ? panel.value.main
    : (presentation.value?.main ?? []),
);
const visibleControls = computed(() =>
  (panel.value?.controls ?? []).filter(
    (control) =>
      moduleActions.has(control.function) && control.supported !== false,
  ),
);
const visibleConsoles = computed(() =>
  (panel.value?.console ?? []).filter(
    (control) =>
      moduleActions.has(control.function) && control.supported !== false,
  ),
);
const unsupportedControls = computed(() =>
  [...(panel.value?.controls ?? []), ...(panel.value?.console ?? [])].filter(
    (control) =>
      control.supported === false ||
      (!moduleActions.has(control.function) &&
        !["reinstall", "repassword"].includes(control.function)),
  ),
);
const hasOperation = (key: string) =>
  auth.can("manageproducts") &&
  host.value?.domainstatus === "Active" &&
  [...(panel.value?.controls ?? []), ...(panel.value?.console ?? [])].some(
    (control) => control.function === key && control.supported !== false,
  );
const canOperation = (key: string) =>
  hasOperation(key) && !panelLoading.value && !panelError.value;
const navigation = computed(() => {
  const tabs = [
    { key: "overview", name: kind.value === "ssl" ? "订购信息" : "基本信息" },
  ];
  if (kind.value === "ssl") tabs.push({ key: "ssl", name: "SSL 证书管理" });
  if (panelHasControls(panel.value))
    tabs.push({ key: "module", name: "控制面板" });
  if (panel.value?.chart_available)
    tabs.push({ key: "charts", name: "资源监控" });
  for (const area of panel.value?.areas ?? [])
    tabs.push({
      key: `${area.renderer === "cloud" ? "cloud" : "custom"}:${area.key}`,
      name: area.name,
    });
  if (presentation.value?.addons || panel.value?.addons)
    tabs.push({ key: "addons", name: "流量包 / 重装次数" });
  if (presentation.value?.downloads)
    tabs.push({ key: "downloads", name: "相关下载" });
  if (auth.can("invoices")) tabs.push({ key: "billing", name: "交易记录" });
  tabs.push({ key: "logs", name: "操作日志" });
  return tabs;
});
const validTabs = computed(
  () =>
    new Set([
      ...navigation.value.map((tab) => tab.key),
      ...(hasOperation("reinstall")
        ? [
            "reinstall",
            ...(["dcim", "dcimcloud", "bms"].includes(kind.value)
              ? ["reinstall-status"]
              : []),
          ]
        : []),
      ...(hasOperation("repassword") ? ["password"] : []),
    ]),
);
const requestedTab = computed(() =>
  typeof route.query.tab === "string"
    ? route.query.tab
    : kind.value === "ssl"
      ? "ssl"
      : "overview",
);
const driverTab = (tab: string) =>
  ["module", "charts", "reinstall", "password", "reinstall-status"].includes(
    tab,
  ) ||
  tab.startsWith("cloud:") ||
  tab.startsWith("custom:");
const selected = computed(() =>
  validTabs.value.has(requestedTab.value) ||
  (panelLoading.value && driverTab(requestedTab.value))
    ? requestedTab.value
    : kind.value === "ssl"
      ? "ssl"
      : "overview",
);
const selectedArea = computed(() =>
  panel.value?.areas.find(
    (area) =>
      `${area.renderer === "cloud" ? "cloud" : "custom"}:${area.key}` ===
      selected.value,
  ),
);
const areaLoading = computed(
  () =>
    driverTab(selected.value) &&
    panelLoading.value &&
    (selected.value !== "module" || !panel.value),
);
const showPassword = ref(false),
  connectionOpen = ref(false),
  remarkOpen = ref(false),
  categoriesOpen = ref(false);
const remark = ref(""),
  actionError = ref(""),
  success = ref(""),
  busy = ref(false),
  verify = ref(false);
const rescueOpen = ref(false),
  rescueId = ref(1),
  consoleLink = ref<ConsoleLink | null>(null);
let operationVersion = 0;
function selectTab(tab: string) {
  if (busy.value || !validTabs.value.has(tab)) return;
  void router.push({ query: { ...route.query, tab } });
}
watch([selected, panelLoading], ([tab, pending]) => {
  if (
    tab === "module" &&
    !pending &&
    panel.value?.power &&
    !panelError.value &&
    !powerLoading.value
  )
    void powerStatus();
});
watch(
  id,
  () => {
    ++operationVersion;
    busy.value =
      showPassword.value =
      connectionOpen.value =
      remarkOpen.value =
      categoriesOpen.value =
      rescueOpen.value =
      verify.value =
        false;
    actionError.value = success.value = "";
    consoleLink.value = null;
  },
  { flush: "sync" },
);
watch(selected, () => {
  if (!busy.value) ++operationVersion;
  consoleLink.value = null;
});
onBeforeUnmount(() => {
  ++operationVersion;
});
function operationDescription(control: ServiceControl) {
  if (control.desc?.trim())
    return (
      new DOMParser()
        .parseFromString(control.desc, "text/html")
        .body.textContent?.trim() || "确认执行此操作？"
    );
  return (
    (
      {
        off: "关机将中断当前服务，请先保存正在运行的任务。",
        reboot: "重启期间网络与服务将暂时中断，请先保存当前任务。",
        hard_off: "强制关机会立即中断服务，尚未保存的数据可能丢失。",
        hard_reboot: "强制重启会立即中断服务，尚未保存的数据可能丢失。",
        on: "确认启动当前服务？",
        bmc: "确认重置当前服务的 BMC 管理环境？",
      } as Record<string, string>
    )[control.function] ?? `确认为当前服务执行${control.name}？`
  );
}
async function operation(control: ServiceControl) {
  if (
    busy.value ||
    !moduleActions.has(control.function) ||
    !canOperation(control.function)
  )
    return;
  if (control.function === "rescue") {
    rescueId.value = 1;
    rescueOpen.value = true;
    return;
  }
  const version = operationVersion,
    hostId = id.value;
  if (
    !(await confirmAction({
      title: `${control.name}确认`,
      message: operationDescription(control),
      detail: `服务：${host.value?.domain || `#${id.value}`}。请确认目标服务无误。`,
      confirmLabel: "确认执行",
      tone: ["off", "reboot", "hard_off", "hard_reboot"].includes(
        control.function,
      )
        ? "danger"
        : "warning",
    }))
  )
    return;
  if (version !== operationVersion || hostId !== id.value) return;
  await executeOperation(control.function);
}
async function executeOperation(
  action: string,
  body: Record<string, unknown> = {},
) {
  if (busy.value || !moduleActions.has(action) || !canOperation(action)) return;
  const version = ++operationVersion,
    hostId = id.value;
  busy.value = true;
  actionError.value = success.value = "";
  consoleLink.value = null;
  try {
    const result = await request<Record<string, unknown>>(
      `/hosts/${hostId}/module/${action}`,
      { method: "PUT", body },
    );
    if (version !== operationVersion || hostId !== id.value) return;
    if (["vnc", "kvm", "ikvm"].includes(action)) {
      consoleLink.value = consoleLaunch(action, result, Number(hostId));
      if (!consoleLink.value)
        throw new Error("服务模块未返回有效的控制台地址，请联系技术支持");
    } else void refreshPowerAfterAction();
    rescueOpen.value = false;
    success.value = typeof result.msg === "string" ? result.msg : "操作已提交";
  } catch (failure) {
    if (version !== operationVersion || hostId !== id.value) return;
    if (
      failure instanceof ApiError &&
      (failure.payload.second_verify ||
        (failure.payload.data &&
          typeof failure.payload.data === "object" &&
          "second_verify" in failure.payload.data))
    )
      verify.value = true;
    actionError.value = errorMessage(failure);
  } finally {
    if (version === operationVersion) busy.value = false;
  }
}
function editRemark() {
  remark.value = host.value?.remark ?? "";
  actionError.value = "";
  remarkOpen.value = true;
}
async function saveRemark() {
  if (busy.value || !host.value || !auth.can("manageproducts")) return;
  const version = ++operationVersion,
    hostId = id.value,
    submittedRemark = remark.value;
  busy.value = true;
  actionError.value = "";
  try {
    await request("/host/remark", {
      method: "POST",
      body: { id: Number(hostId), remark: submittedRemark },
    });
    if (version !== operationVersion || hostId !== id.value || !host.value)
      return;
    host.value.remark = submittedRemark;
    success.value = "备注已保存";
    remarkOpen.value = false;
  } catch (failure) {
    if (version === operationVersion) actionError.value = errorMessage(failure);
  } finally {
    if (version === operationVersion) busy.value = false;
  }
}
async function autoRenew() {
  if (
    busy.value ||
    !host.value ||
    !actions.value?.auto_renew ||
    !auth.can("manageproducts")
  )
    return;
  const version = ++operationVersion,
    hostId = id.value,
    next = Number(host.value.initiative_renew) ? 0 : 1;
  busy.value = true;
  actionError.value = "";
  try {
    await request(`/hosts/${hostId}/renew`, {
      method: "PUT",
      body: { initiative_renew: next },
    });
    if (version !== operationVersion || hostId !== id.value || !host.value)
      return;
    host.value.initiative_renew = next;
    success.value = "自动续费设置已更新";
  } catch (failure) {
    if (version === operationVersion) actionError.value = errorMessage(failure);
  } finally {
    if (version === operationVersion) busy.value = false;
  }
}
async function copy(value: string) {
  const version = operationVersion;
  try {
    await navigator.clipboard.writeText(value);
    if (version === operationVersion) success.value = "已复制";
  } catch {
    if (version === operationVersion)
      actionError.value = "当前浏览器不允许复制，请手动选择文本";
  }
}
function operationSubmitted(operation: string, hostId: string) {
  if (selected.value !== operation || id.value !== hostId) return;
  if (operation === "reinstall" && validTabs.value.has("reinstall-status"))
    selectTab("reinstall-status");
  else void refreshPowerAfterAction();
}
</script>
<template>
  <div class="service-detail" :data-service-kind="kind">
    <header class="ui-page-heading">
      <div>
        <RouterLink to="/services" class="ui-back"
          ><ArrowLeft :size="14" /> 产品 / 服务</RouterLink
        >
        <h1 class="ui-page-title">
          {{ title }} <StatusBadge v-if="host" :status="host.domainstatus" />
        </h1>
      </div>
      <div class="ui-actions" v-if="host && auth.can('orders')">
        <RouterLink
          v-if="actions?.renew"
          class="ui-button"
          :to="`/services/${id}/renew`"
          >续费</RouterLink
        ><RouterLink
          v-if="actions?.upgrade_configuration || actions?.upgrade_product"
          class="ui-button"
          :to="{
            path: `/services/${id}/upgrade`,
            query: {
              mode: actions?.upgrade_configuration
                ? 'configuration'
                : 'product',
            },
          }"
          >升降级</RouterLink
        ><RouterLink
          v-if="actions?.cancel"
          class="ui-button"
          :to="`/services/${id}/cancel`"
          >申请取消</RouterLink
        >
      </div>
    </header>
    <div
      v-if="loading"
      class="service-skeleton"
      role="status"
      aria-live="polite"
      aria-label="正在加载服务详情"
    >
      <span class="service-skeleton-bar" /><span
        class="service-skeleton-bar"
      /><span class="service-skeleton-bar" /><span class="ui-muted"
        >正在加载服务详情…</span
      >
    </div>
    <section v-else-if="error" class="ui-card ui-state" role="alert">
      <p>{{ error }}</p>
      <button class="ui-button" @click="reload">重新加载</button>
    </section>
    <template v-else-if="data && host && presentation">
      <ServiceSummary
        :detail="data"
        :power="panel?.power ? power : undefined"
        :power-loading="panel?.power && powerLoading"
        @edit-remark="editRemark"
        @connection="connectionOpen = true"
        @categories="categoriesOpen = true"
      />
      <ActionFeedback :error="actionError" :success="success" />
      <div class="service-navigation ui-card">
        <div
          class="ui-tabs service-tabs"
          role="tablist"
          aria-label="服务详情功能"
        >
          <button
            v-for="item in navigation"
            :key="item.key"
            class="ui-tab"
            role="tab"
            :id="`service-tab-${item.key.replace(/[^a-zA-Z0-9_-]/g, '-')}`"
            aria-controls="service-active-panel"
            :aria-selected="selected === item.key"
            :class="{ active: selected === item.key }"
            :disabled="busy"
            @click="selectTab(item.key)"
          >
            {{ item.name }}
          </button>
        </div>
        <div
          v-if="panelLoading"
          class="service-discovery"
          role="status"
          data-module-loading
        >
          <LoaderCircle
            :size="14"
            class="service-rotating"
          />正在读取产品控制能力…
        </div>
        <div
          v-else-if="panelError"
          class="service-discovery ui-error"
          role="alert"
        >
          {{ panelError }}
          <button class="ui-button ui-button--ghost" @click="loadPanel">
            重新读取控制能力
          </button>
        </div>
      </div>
      <Transition name="service-panel" mode="out-in">
        <div
          id="service-active-panel"
          role="tabpanel"
          :key="`${id}:${selected}`"
          :aria-labelledby="`service-tab-${selected.replace(/[^a-zA-Z0-9_-]/g, '-')}`"
          class="service-panel-content"
          data-service-panel
          :aria-busy="areaLoading"
        >
          <div
            v-if="areaLoading"
            class="ui-card service-panel-loading"
            role="status"
          >
            <span class="ui-spinner" />正在加载控制面板…
          </div>
          <section
            v-else-if="
              driverTab(selected) && selected !== 'module' && panelError
            "
            class="ui-card"
            role="alert"
          >
            <p>{{ panelError }}</p>
            <button class="ui-button" @click="loadPanel">重新加载面板</button>
          </section>
          <ServiceOverview
            v-else-if="selected === 'overview'"
            :detail="data"
            :main="mainFields"
            :module-loading="panelLoading"
            :nat-available="Boolean(presentation.nat || panel?.nat)"
            :usage="Boolean(presentation.usage || panel?.usage)"
            :busy="busy"
            @auto-renew="autoRenew"
          />
          <section
            v-else-if="selected === 'module'"
            class="ui-card service-controls"
          >
            <div class="ui-section-heading">
              <h2>控制面板</h2>
              <button
                class="ui-button"
                :aria-busy="panelLoading"
                @click="loadPanel"
              >
                <RotateCw
                  :size="14"
                  :class="{ 'service-rotating': panelLoading }"
                />刷新控制面板
              </button>
            </div>
            <div
              v-if="panel?.power"
              class="service-power"
              :data-power-status="power"
            >
              <span
                :class="[
                  'service-power-indicator',
                  {
                    'is-on': power === 'on',
                    'is-processing':
                      powerLoading || processingPowerStates.has(power),
                  },
                ]"
              /><strong
                >电源状态：{{ powerLoading ? "读取中…" : powerLabel }}</strong
              ><span class="ui-muted">{{ powerDescription }}</span
              ><button
                class="ui-button ui-button--ghost"
                :disabled="powerLoading || panelLoading"
                @click="powerStatus"
              >
                刷新电源状态
              </button>
              <p v-if="powerError" class="ui-error" role="alert">
                {{ powerError }}
              </p>
            </div>
            <template v-if="auth.can('manageproducts')">
              <div v-if="visibleControls.length" class="service-control-group">
                <h3>电源与系统</h3>
                <div class="ui-actions">
                  <button
                    v-for="control in visibleControls"
                    :key="control.function"
                    class="ui-button"
                    :disabled="busy || panelLoading || Boolean(panelError)"
                    @click="operation(control)"
                  >
                    {{ control.name }}
                  </button>
                </div>
              </div>
              <div v-if="visibleConsoles.length" class="service-control-group">
                <h3>远程控制台</h3>
                <div class="ui-actions">
                  <button
                    v-for="control in visibleConsoles"
                    :key="control.function"
                    class="ui-button"
                    :disabled="busy || panelLoading || Boolean(panelError)"
                    @click="operation(control)"
                  >
                    {{ control.name }}
                  </button>
                </div>
              </div>
              <div
                v-if="hasOperation('reinstall') || hasOperation('repassword')"
                class="service-control-group"
              >
                <h3>系统管理</h3>
                <div class="ui-actions">
                  <button
                    v-if="hasOperation('reinstall')"
                    class="ui-button"
                    :disabled="busy || panelLoading || Boolean(panelError)"
                    @click="selectTab('reinstall')"
                  >
                    重装系统</button
                  ><button
                    v-if="hasOperation('repassword')"
                    class="ui-button"
                    :disabled="busy || panelLoading || Boolean(panelError)"
                    @click="selectTab('password')"
                  >
                    重置密码</button
                  ><button
                    v-if="
                      hasOperation('reinstall') &&
                      ['dcim', 'dcimcloud', 'bms'].includes(kind)
                    "
                    class="ui-button"
                    :disabled="busy || panelLoading || Boolean(panelError)"
                    @click="selectTab('reinstall-status')"
                  >
                    查看重装进度
                  </button>
                </div>
              </div>
            </template>
            <p v-else class="ui-muted">
              此子账户可查看服务状态，不能执行产品管理操作。
            </p>
            <p v-if="unsupportedControls.length" class="ui-notice">
              当前模块的部分管理功能暂不可用，请联系技术支持。
            </p>
            <div v-if="consoleLink" class="ui-notice">
              <a
                class="ui-button ui-button--primary"
                :href="consoleLink.url"
                target="_blank"
                rel="noopener noreferrer"
                referrerpolicy="no-referrer"
                >{{ consoleLink.label }}</a
              >
              <p v-if="consoleLink.download" class="ui-muted">
                下载凭证短时有效；如已过期，请重新获取控制台。
              </p>
            </div>
          </section>
          <ChartsPanel
            v-else-if="selected === 'charts' && panel"
            embedded
            :capabilities="capabilities"
          />
          <CloudPanel
            v-else-if="selectedArea?.renderer === 'cloud' && panel"
            embedded
            :section="selectedArea.key"
            :capabilities="capabilities"
          />
          <CustomPanel
            v-else-if="selectedArea?.renderer === 'readonly'"
            embedded
            :panel-key="selectedArea.key"
          />
          <OperationPanel
            v-else-if="
              ['logs', 'downloads', 'reinstall', 'password'].includes(selected)
            "
            embedded
            :operation="selected"
            @submitted="operationSubmitted"
          />
          <LifecyclePanel
            v-else-if="['billing', 'reinstall-status'].includes(selected)"
            embedded
            :lifecycle="selected"
          />
          <SslPanel v-else-if="selected === 'ssl'" embedded />
          <AddOnsPanel v-else-if="selected === 'addons'" embedded />
        </div>
      </Transition>
    </template>
  </div>
  <UiDialog
    v-model:open="connectionOpen"
    title="登录信息"
    @close="showPassword = false"
    ><dl v-if="host" class="ui-description">
      <dt>IP 地址</dt>
      <dd>{{ host.dedicatedip || "—" }}</dd>
      <dt>附加 IP</dt>
      <dd>{{ host.assignedips?.join(", ") || "—" }}</dd>
      <dt>用户名</dt>
      <dd>{{ host.username || "—" }}</dd>
      <dt v-if="host.port">端口</dt>
      <dd v-if="host.port">{{ host.port }}</dd>
      <dt>密码</dt>
      <dd>
        <span>{{ showPassword ? host.password : "••••••••" }}</span
        ><button
          class="ui-icon-button"
          :aria-label="showPassword ? '隐藏密码' : '显示密码'"
          @click="showPassword = !showPassword"
        >
          <EyeOff v-if="showPassword" :size="16" /><Eye
            v-else
            :size="16"
          /></button
        ><button
          v-if="host.password"
          class="ui-icon-button"
          aria-label="复制密码"
          @click="copy(host.password)"
        >
          <Copy :size="14" />
        </button>
      </dd></dl
  ></UiDialog>
  <UiDialog
    v-model:open="remarkOpen"
    title="修改备注"
    :pending="busy"
    initial-focus="[data-service-remark]"
    ><form class="ui-stack" @submit.prevent="saveRemark">
      <label class="ui-field"
        >服务备注<input
          data-service-remark
          v-model="remark"
          class="ui-input"
          maxlength="200"
          :disabled="busy"
          aria-label="新的服务备注" /></label
      ><ActionFeedback :error="actionError" />
      <div class="theme-dialog-actions">
        <button
          type="button"
          class="ui-button"
          :disabled="busy"
          @click="remarkOpen = false"
        >
          取消</button
        ><button class="ui-button ui-button--primary" :disabled="busy">
          保存备注
        </button>
      </div>
    </form></UiDialog
  >
  <UiDialog v-model:open="categoriesOpen" title="管理分类" size="large"
    ><HostCategories v-if="categoriesOpen" :host-id="Number(id)"
  /></UiDialog>
  <UiDialog
    v-model:open="rescueOpen"
    title="救援系统"
    :pending="busy"
    initial-focus="[data-rescue-system]"
    ><p class="ui-muted">
      服务 #{{ id }}：此操作会切换服务启动环境，请先保存当前任务。
    </p>
    <form
      class="ui-stack"
      @submit.prevent="executeOperation('rescue', { rescue_id: rescueId })"
    >
      <label class="ui-field"
        >操作系统<select
          data-rescue-system
          v-model.number="rescueId"
          class="ui-input"
          :disabled="busy"
        >
          <option :value="1">Linux</option>
          <option :value="2">Windows</option>
        </select></label
      ><ActionFeedback :error="actionError" />
      <div class="theme-dialog-actions">
        <button
          type="button"
          class="ui-button"
          :disabled="busy"
          @click="rescueOpen = false"
        >
          取消</button
        ><button class="ui-button ui-button--primary" :disabled="busy">
          确认启动救援系统
        </button>
      </div>
    </form></UiDialog
  >
  <VerificationDialog
    v-if="verify"
    @close="verify = false"
    @verified="
      verify = false;
      success = '验证完成，请重新确认操作';
    "
  />
</template>
<style scoped>
.service-navigation {
  margin: var(--space-6) 0;
  padding-top: var(--space-2);
  padding-bottom: var(--space-2);
}
.service-tabs {
  flex-wrap: nowrap;
  overflow-x: auto;
  scrollbar-width: thin;
}
.service-tabs .ui-tab {
  white-space: nowrap;
  flex: 0 0 auto;
}
.service-discovery {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--space-2);
  padding: var(--space-3) 0;
  border-top: 1px solid var(--color-border);
  color: var(--color-text-secondary);
}
.service-power {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--space-3);
  padding: var(--space-5) 0;
}
.service-power-indicator {
  width: 12px;
  height: 12px;
  flex: 0 0 12px;
  border-radius: var(--radius-pill);
  background: var(--color-text-muted);
}
.service-power-indicator.is-on {
  background: var(--color-success);
}
.service-power-indicator.is-processing {
  background: var(--color-warning);
  animation: service-pulse 1s ease-in-out infinite;
}
.service-control-group + .service-control-group {
  margin-top: var(--space-6);
}
.service-control-group h3 {
  font-size: var(--font-size-base);
  color: var(--color-text-secondary);
  margin-bottom: var(--space-3);
}
.service-panel-content {
  min-width: 0;
}
.service-panel-loading {
  min-height: 160px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-3);
}
.service-skeleton {
  display: grid;
  gap: var(--space-4);
  padding: var(--space-6);
  border-radius: var(--radius-panel);
  background: var(--color-surface);
}
.service-skeleton-bar {
  display: block;
  height: 36px;
  background: var(--color-border);
  border-radius: var(--radius-control);
  animation: service-pulse 1.5s ease-in-out infinite;
}
.service-skeleton-bar:nth-child(2) {
  width: 70%;
}
.service-skeleton-bar:nth-child(3) {
  width: 45%;
}
.service-rotating {
  animation: service-spin 1s linear infinite;
}
.service-panel-enter-active {
  transition:
    opacity var(--duration-normal),
    transform var(--duration-normal);
}
.service-panel-leave-active {
  transition: opacity var(--duration-fast);
  pointer-events: none;
}
.service-panel-enter-from {
  opacity: 0;
  transform: translateY(6px);
}
.service-panel-leave-to {
  opacity: 0;
}
@keyframes service-spin {
  to {
    transform: rotate(360deg);
  }
}
@keyframes service-pulse {
  50% {
    opacity: 0.45;
  }
}
@media (prefers-reduced-motion: reduce) {
  .service-panel-enter-active,
  .service-panel-leave-active {
    transition: none;
  }
  .service-rotating,
  .service-power-indicator.is-processing,
  .service-skeleton-bar {
    animation: none;
  }
}
</style>
