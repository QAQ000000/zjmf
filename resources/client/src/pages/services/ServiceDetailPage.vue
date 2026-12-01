<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { Eye, EyeOff, Copy, ArrowLeft, RotateCw } from "@lucide/vue";
import { request, ApiError, errorMessage } from "@/api/http";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { date, money, enumLabel } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
import HostCategories from "@/components/HostCategories.vue";
import { consoleLaunch } from "@/modules/services/console";
import type { ConsoleLink } from "@/modules/services/console";
import VerificationDialog from "@/components/VerificationDialog.vue";
import UiDialog from "@/components/UiDialog.vue";

interface Host {
  id: number;
  type?: string;
  product_name?: string;
  productname?: string;
  name?: string;
  domain: string;
  dedicatedip: string;
  assignedips: string[];
  domainstatus: string;
  password: string;
  username: string;
  remark: string;
  amount: string;
  billingcycle: string;
  nextduedate: number;
  regdate: number;
  initiative_renew: number;
  config_option: { key: string; value: unknown }[];
  custom_field: { name: string; value: unknown }[];
}
interface Capability {
  type: string;
  function: string;
  name: string;
  desc?: string;
}
const route = useRoute(),
  auth = useAuthStore(),
  id = computed(() => String(route.params.id));
const cycleLabel = (value: unknown) =>
  enumLabel(auth.bootstrap?.labels?.billing_cycle, value);
const { data, loading, error, reload } = useResource<{ host: Host }>(
  computed(() => `/hosts/${id.value}`),
);
const tab = ref("overview"),
  showPassword = ref(false),
  remark = ref(""),
  actionError = ref(""),
  success = ref(""),
  busy = ref(false),
  verify = ref(false),
  capabilities = ref<Capability[]>([]),
  moduleError = ref(""),
  power = ref(""),
  powerDescription = ref(""),
  powerError = ref(""),
  powerLoading = ref(false),
  rescueOpen = ref(false),
  rescueId = ref(1),
  consoleLink = ref<ConsoleLink | null>(null);
const nat = ref<{ nat_acl: string; nat_web: string } | null>(null),
  natError = ref(""),
  natLoading = ref(false);
const allowed = [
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
];
let operationVersion = 0;
const powerLabel = computed(
  () =>
    (
      ({ on: "运行中", off: "已关机", unknown: "未知" }) as Record<
        string,
        string
      >
    )[power.value] ?? power.value,
);
watch(id, () => {
  nat.value = null;
  natError.value = "";
  natLoading.value = false;
  operationVersion++;
  rescueOpen.value = false;
  consoleLink.value = null;
  tab.value = "overview";
  capabilities.value = [];
  power.value = "";
  moduleError.value = "";
  powerError.value = "";
  powerLoading.value = false;
  busy.value = false;
  actionError.value = "";
  success.value = "";
  showPassword.value = false;
  verify.value = false;
});
const cloudSections = computed(() =>
  data.value?.host.type === "dcimcloud"
    ? capabilities.value.filter(
        (row) =>
          row.type === "custom" &&
          [
            "snapshot",
            "security_groups",
            "setting",
            "nat_acl",
            "nat_web",
          ].includes(row.function),
      )
    : [],
);
const controls = computed(() =>
  capabilities.value.filter((c) => allowed.includes(c.function)),
);
async function powerStatus() {
  if (powerLoading.value) return;
  const hostId = id.value;
  powerLoading.value = true;
  powerError.value = "";
  try {
    const result = await request<{
      power?: string;
      status?: string;
      des?: string;
      msg?: string;
    }>(`/hosts/${hostId}/module/status`, { query: { type: "host" } });
    if (hostId !== id.value) return;
    power.value = result.data.status ?? result.data.power ?? "unknown";
    powerDescription.value = result.data.des ?? result.data.msg ?? "";
  } catch (failure) {
    if (hostId === id.value) powerError.value = errorMessage(failure);
  } finally {
    if (hostId === id.value) powerLoading.value = false;
  }
}
async function modules() {
  const hostId = id.value;
  tab.value = "module";
  moduleError.value = "";
  power.value = "";
  powerError.value = "";
  try {
    const result = await request<Capability[]>(`/hosts/${hostId}/module`);
    if (hostId !== id.value) return;
    capabilities.value = result.data;
    if (capabilities.value.some((row) => row.function === "status"))
      await powerStatus();
  } catch (e) {
    if (hostId === id.value) moduleError.value = errorMessage(e);
  }
}
function operationDescription(action:string):string {
    const description=controls.value.find(control=>control.function===action)?.desc
    if(typeof description==='string'&&description.trim())return new DOMParser().parseFromString(description,'text/html').body.textContent?.trim()||description
    return ({off:'关机将中断当前服务，请先保存正在运行的任务。',reboot:'重启期间网络与服务将暂时中断，请先保存当前任务。',hard_off:'强制关机会立即中断服务，尚未保存的数据可能丢失。',hard_reboot:'强制重启会立即中断服务，尚未保存的数据可能丢失。',on:'确认启动当前服务？',bmc:'确认重置当前服务的 BMC 管理环境？',vnc:'为当前服务生成 VNC 控制台入口。',kvm:'为当前服务生成 KVM 控制台入口。',ikvm:'为当前服务生成 IKVM 控制台入口。'} as Record<string,string>)[action]??'确认执行当前服务操作？'
  }
async function operation(action: string) {
  const version=operationVersion,hostId=id.value;
  if (
    busy.value ||
    !auth.can("manageproducts") ||
    !controls.value.some((control) => control.function === action)
  )
    return;
  if (action === "rescue") {
    rescueId.value = 1;
    rescueOpen.value = true;
    return;
  }
  if (
    !(await confirmAction({title:`${controls.value.find(control => control.function === action)?.name ?? action}确认`,message:operationDescription(action),detail:`服务：${data.value?.host.domain || `#${id.value}`}。请确认目标服务无误。`,confirmLabel:"确认执行",tone:["off","reboot","hard_off","hard_reboot"].includes(action) ? "danger" : "warning"}))
  )
    return;
  if(version!==operationVersion||hostId!==id.value)return;
  await executeOperation(action);
}
async function submitRescue() {
  if (!rescueOpen.value || ![1, 2].includes(rescueId.value)) return;
  await executeOperation("rescue", { rescue_id: rescueId.value });
}
async function executeOperation(
  action: string,
  body: Record<string, unknown> = {},
) {
  if (
    busy.value ||
    !auth.can("manageproducts") ||
    !controls.value.some((control) => control.function === action)
  )
    return;
  const version = ++operationVersion,
    hostId = id.value;
  busy.value = true;
  actionError.value = "";
  success.value = "";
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
    }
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
async function loadNat() {
  if (natLoading.value) return;
  const hostId = id.value;
  natLoading.value = true;
  natError.value = "";
  nat.value = null;
  try {
    const result = await request<{ nat_acl: string; nat_web: string }>(
      `/hosts/${hostId}/nat`,
    );
    if (hostId === id.value) nat.value = result.data;
  } catch (failure) {
    if (hostId === id.value) natError.value = errorMessage(failure);
  } finally {
    if (hostId === id.value) natLoading.value = false;
  }
}
async function saveRemark() {
  busy.value = true;
  actionError.value = "";
  try {
    await request("/host/remark", {
      method: "POST",
      body: { id: Number(id.value), remark: remark.value },
    });
    success.value = "备注已保存";
    await reload();
  } catch (e) {
    actionError.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function autoRenew() {
  if (!data.value) return;
  busy.value = true;
  try {
    await request(`/hosts/${id.value}/renew`, {
      method: "PUT",
      body: { initiative_renew: data.value.host.initiative_renew ? 0 : 1 },
    });
    await reload();
  } catch (e) {
    actionError.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function copy(value: string) {
  try {
    await navigator.clipboard.writeText(value);
    success.value = "已复制";
  } catch {
    actionError.value = "当前浏览器不允许复制，请手动选择文本";
  }
}
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <RouterLink to="/services" class="ui-muted"
        ><ArrowLeft :size="14" /> 产品 / 服务</RouterLink
      >
      <h1 class="ui-page-title">
        {{
          data?.host.product_name ||
          data?.host.productname ||
          data?.host.name ||
          "服务详情"
        }}
        <StatusBadge :status="data?.host.domainstatus" />
      </h1>
    </div>
    <div class="ui-actions" v-if="auth.can('orders')">
      <RouterLink class="ui-button" :to="`/services/${id}/renew`"
        >续费</RouterLink
      ><RouterLink class="ui-button" :to="`/services/${id}/upgrade`"
        >升降级</RouterLink
      ><RouterLink class="ui-button" :to="`/services/${id}/cancel`"
        >申请取消</RouterLink
      >
    </div>
  </header>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><div class="ui-tabs ui-card">
      <button class="ui-tab" :class="{ active: tab === 'overview' }" @click="tab = 'overview'">
        基本信息</button
      ><button class="ui-tab" :class="{ active: tab === 'module' }" @click="modules">
        控制面板</button
      ><RouterLink :to="`/services/${id}/logs`">操作日志</RouterLink
      ><RouterLink :to="`/services/${id}/downloads`">相关下载</RouterLink
      ><RouterLink :to="`/services/${id}/addons`">流量包 / 重装次数</RouterLink
      ><RouterLink v-if="data?.host.type === 'ssl'" :to="`/services/${id}/ssl`"
        >SSL 证书管理</RouterLink
      >
    </div>
    <ActionFeedback :error="actionError" :success="success" />
    <div class="service-grid" v-if="data && tab === 'overview'">
      <section class="ui-card">
        <h2>连接信息</h2>
        <dl class="ui-description">
          <dt>服务标识</dt>
          <dd>{{ data.host.domain || "—" }}</dd>
          <dt>IP 地址</dt>
          <dd>
            {{ data.host.dedicatedip || "—" }}
            <button
              v-if="data.host.dedicatedip"
              class="ui-icon-button"
              aria-label="复制 IP"
              @click="copy(data.host.dedicatedip)"
            >
              <Copy :size="14" />
            </button>
          </dd>
          <dt>附加 IP</dt>
          <dd>{{ data.host.assignedips?.join(", ") || "—" }}</dd>
          <dt>用户名</dt>
          <dd>{{ data.host.username || "—" }}</dd>
          <dt>密码</dt>
          <dd>
            <span>{{ showPassword ? data.host.password : "••••••••" }}</span
            ><button
              class="ui-icon-button"
              :aria-label="showPassword ? '隐藏密码' : '显示密码'"
              @click="showPassword = !showPassword"
            >
              <EyeOff v-if="showPassword" :size="16" /><Eye v-else :size="16" />
            </button>
          </dd>
        </dl>
      </section>
      <section class="ui-card">
        <h2>订购信息</h2>
        <dl class="ui-description">
          <dt>周期费用</dt>
          <dd>
            {{ auth.bootstrap?.currency?.prefix
            }}{{ money(data.host.amount) }} /
            {{ cycleLabel(data.host.billingcycle) }}
          </dd>
          <dt>订购时间</dt>
          <dd>{{ date(data.host.regdate) }}</dd>
          <dt>到期时间</dt>
          <dd>{{ date(data.host.nextduedate) }}</dd>
          <dt>自动续费</dt>
          <dd>
            {{ data.host.initiative_renew ? "开启" : "关闭" }}
            <button
              v-if="auth.can('manageproducts')"
              class="ui-button"
              :disabled="busy"
              @click="autoRenew"
            >
              {{ data.host.initiative_renew ? "关闭" : "开启" }}
            </button>
          </dd>
        </dl>
      </section>
      <section class="ui-card">
        <h2>产品配置</h2>
        <dl class="ui-description">
          <template v-for="option in data.host.config_option" :key="option.key"
            ><dt>{{ option.key }}</dt>
            <dd>{{ option.value }}</dd></template
          ><template v-for="field in data.host.custom_field" :key="field.name"
            ><dt>{{ field.name }}</dt>
            <dd>{{ field.value }}</dd></template
          >
        </dl>
      </section>
      <HostCategories :host-id="Number(id)" />
      <section class="ui-card" v-if="data.host.type === 'dcimcloud'">
        <div class="ui-section-heading">
          <h2>NAT 连接信息</h2>
          <button class="ui-button" :disabled="natLoading" @click="loadNat">
            {{ natLoading ? "读取中…" : nat ? "刷新连接信息" : "读取连接信息" }}
          </button>
        </div>
        <p v-if="natError" class="ui-error">{{ natError }}</p>
        <dl class="ui-description" v-if="nat">
          <dt>远程连接地址</dt>
          <dd>
            {{ nat.nat_acl || "未提供" }}
            <button
              v-if="nat.nat_acl"
              class="ui-icon-button"
              aria-label="复制远程连接地址"
              @click="copy(nat.nat_acl)"
            >
              <Copy :size="14" />
            </button>
          </dd>
          <dt>建站解析</dt>
          <dd>
            {{ nat.nat_web || "未提供" }}
            <button
              v-if="nat.nat_web"
              class="ui-icon-button"
              aria-label="复制建站解析"
              @click="copy(nat.nat_web)"
            >
              <Copy :size="14" />
            </button>
          </dd>
        </dl>
        <p v-else class="ui-muted">
          按需读取当前服务提供的 NAT 地址与解析文本。
        </p>
      </section>
      <section class="ui-card" v-if="auth.can('manageproducts')">
        <h2>备注</h2>
        <p class="ui-muted">{{ data.host.remark || "暂无备注" }}</p>
        <form @submit.prevent="saveRemark">
          <input
            class="ui-input"
            v-model="remark"
            maxlength="200"
            aria-label="新的服务备注"
            placeholder="输入新的服务备注"
          /><button class="ui-button ui-button--primary" :disabled="busy">
            保存备注
          </button>
        </form>
      </section>
    </div>
    <section v-if="tab === 'module'" class="ui-card">
      <div class="ui-section-heading">
        <h2>控制面板</h2>
        <button class="ui-button" @click="modules">
          <RotateCw :size="14" />刷新
        </button>
      </div>
      <div
        v-if="capabilities.some((c) => c.function === 'status')"
        class="ui-notice"
      >
        <span
          >电源状态：{{
            powerLoading ? "读取中…" : powerLabel || "尚未获取"
          }}</span
        ><span v-if="powerDescription" class="ui-muted">
          {{ powerDescription }}</span
        ><button
          class="ui-button ui-button--ghost"
          :disabled="powerLoading"
          @click="powerStatus"
        >
          刷新电源状态
        </button>
        <p v-if="powerError" class="ui-error">{{ powerError }}</p>
      </div>
      <RouterLink
        v-if="capabilities.some((c) => c.function === 'module_chart')"
        :to="`/services/${id}/charts`"
        class="ui-button"
        >查看运行图表</RouterLink
      >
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
      <div v-if="cloudSections.length" class="ui-actions">
        <RouterLink
          v-for="section in cloudSections"
          :key="section.function"
          :to="{
            path: `/services/${id}/cloud`,
            query: { section: section.function },
          }"
          class="ui-button"
          >{{ section.name }}</RouterLink
        >
      </div>
      <p v-if="moduleError" class="ui-error">{{ moduleError }}</p>
      <p v-else-if="!capabilities.length" class="ui-muted">
        当前服务未开放控制操作。
      </p>
      <div class="ui-actions">
        <RouterLink
          v-for="panel in capabilities.filter((c) => c.type === 'custom')"
          :key="panel.function"
          class="ui-button"
          :to="`/services/${id}/module/${encodeURIComponent(panel.function)}`"
          >{{ panel.name }} · 只读预览</RouterLink
        >
      </div>
      <div class="ui-actions" v-if="auth.can('manageproducts')">
        <button
          v-for="control in controls"
          :key="control.function"
          class="ui-button"
          :disabled="busy"
          @click="operation(control.function)"
        >
          {{ control.name }}</button
        ><RouterLink
          v-if="capabilities.some((c) => c.function === 'reinstall')"
          :to="`/services/${id}/reinstall`"
          class="ui-button"
          >重装系统</RouterLink
        ><RouterLink
          v-if="capabilities.some((c) => c.function === 'repassword')"
          :to="`/services/${id}/password`"
          class="ui-button"
          >重置密码</RouterLink
        >
      </div>
    </section></PageState
  >
  <UiDialog v-model:open="rescueOpen" title="救援系统" :pending="busy" size="large" initial-focus="[data-rescue-system]">
      <p class="ui-muted">服务 #{{id}}：请选择要启动的救援系统。此操作会切换服务启动环境，请先保存当前任务。</p>
      <form class="ui-stack" @submit.prevent="submitRescue">
        <label class="ui-field">操作系统<select v-model.number="rescueId" class="ui-input" data-rescue-system :disabled="busy"><option :value="1">Linux</option><option :value="2">Windows</option></select></label>
        <ActionFeedback :error="actionError"/>
        <div class="theme-dialog-actions"><button class="ui-button" type="button" :disabled="busy" @click="rescueOpen=false">取消</button><button class="ui-button ui-button--primary" :disabled="busy">{{busy?'正在启动…':'确认启动救援系统'}}</button></div>
      </form>
  </UiDialog>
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
.service-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-6);
}
.ui-tabs.ui-card {
  margin-bottom: var(--space-6);
}
@media (max-width: 800px) {
  .service-grid {
    grid-template-columns: 1fr;
  }
}
</style>
