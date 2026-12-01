<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { ArrowLeft, RefreshCw } from "@lucide/vue";
import { ApiError, errorMessage, request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { date, money } from "@/utils/format";
import {
  partitionInput,
  reinstallPolling,
  reinstallProgress,
  type ReinstallTask,
} from "@/modules/services/lifecycle";
import ActionFeedback from "@/components/ActionFeedback.vue";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import VerificationDialog from "@/components/VerificationDialog.vue";
interface Payment {
  source: string;
  record_id: number;
  item_id: number;
  invoice_id: number;
  trans_id: string;
  pay_time: number;
  gateway: string;
  type_label: string;
  amount_in: string;
  amount_out: string;
  refund: number;
}
interface Status {
  task: ReinstallTask;
  pending: boolean;
  can_cancel: boolean;
  can_resume: boolean;
}
const props = withDefaults(
  defineProps<{ embedded?: boolean; lifecycle?: string }>(),
  { embedded: false },
);
const route = useRoute(),
  auth = useAuthStore(),
  id = computed(() => String(route.params.id)),
  billing = computed(
    () => (props.lifecycle ?? route.params.lifecycle) === "billing",
  );
const page = ref(1),
  total = ref(0),
  payments = ref<Payment[]>([]),
  currency = ref({ prefix: "", suffix: "" }),
  status = ref<Status | null>(null);
const loading = ref(false),
  busy = ref(false),
  error = ref(""),
  success = ref(""),
  verify = ref(false),
  partition = ref(""),
  polls = ref(0),
  auto = ref(true);
let timer: ReturnType<typeof setTimeout> | undefined,
  controller: AbortController | undefined,
  version = 0,
  contextVersion = 0;
function stop() {
  if (timer) clearTimeout(timer);
  timer = undefined;
  controller?.abort();
  controller = undefined;
}
async function load(manual = false) {
  stop();
  const current = ++version;
  controller = new AbortController();
  const signal = controller.signal;
  if (manual) {
    polls.value = 0;
    auto.value = true;
  }
  loading.value = status.value === null && payments.value.length === 0;
  error.value = "";
  try {
    if (billing.value) {
      if (!auth.can("invoices")) return;
      const result = await request<{
        list: Payment[];
        total: number;
        currency: typeof currency.value;
      }>(`/hosts/${id.value}/billing`, {
        query: { page: page.value, limit: 20 },
        signal,
      });
      if (current !== version) return;
      payments.value = result.data.list;
      total.value = result.data.total;
      currency.value = result.data.currency;
    } else {
      const result = await request<Status>(
        `/hosts/${id.value}/reinstall/status`,
        { signal },
      );
      if (current !== version) return;
      status.value = result.data;
      polls.value++;
      if (
        result.data.pending &&
        auto.value &&
        polls.value < reinstallPolling.maximum
      )
        timer = setTimeout(() => load(), reinstallPolling.interval);
      else if (polls.value >= reinstallPolling.maximum) auto.value = false;
    }
  } catch (failure) {
    if (current === version && !signal.aborted) {
      error.value = errorMessage(failure);
      auto.value = false;
    }
  } finally {
    if (current === version) loading.value = false;
  }
}
function toggle() {
  auto.value = !auto.value;
  if (auto.value) void load(true);
  else stop();
}
async function act(action: "cancel" | "resume") {
  const hostId = id.value,
    context = contextVersion;
  if (
    busy.value ||
    !auth.can("manageproducts") ||
    !status.value?.[action === "cancel" ? "can_cancel" : "can_resume"]
  )
    return;
  let body = {};
  try {
    if (action === "resume")
      body = { disk_part: partitionInput(partition.value) };
  } catch (failure) {
    error.value = errorMessage(failure);
    return;
  }
  if (
    !(await confirmAction({
      title: action === "cancel" ? "取消当前服务任务" : "继续重装系统",
      message:
        action === "cancel"
          ? "确认取消当前任务？供应商已执行的数据变更无法撤回。"
          : "确认使用上述分区参数继续重装？请确认已完成备份。",
      detail: `服务 #${id.value}。${action === "cancel" ? "设备已执行的数据变更无法撤回。" : "将使用当前填写的分区参数继续安装，请核对磁盘并确认备份。"}`,
      confirmLabel: action === "cancel" ? "取消任务" : "继续重装",
      tone: "danger",
    }))
  )
    return;
  if (
    context !== contextVersion ||
    hostId !== id.value ||
    busy.value ||
    !auth.can("manageproducts") ||
    !status.value?.[action === "cancel" ? "can_cancel" : "can_resume"]
  )
    return;
  stop();
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    const result = await request(`/hosts/${hostId}/reinstall/${action}`, {
      method: "POST",
      body,
    });
    if (context !== contextVersion) return;
    success.value = typeof result.msg === "string" ? result.msg : "操作已提交";
    await load(true);
  } catch (failure) {
    if (context !== contextVersion) return;
    error.value = errorMessage(failure);
    if (
      failure instanceof ApiError &&
      failure.payload.data &&
      typeof failure.payload.data === "object" &&
      "second_verify" in failure.payload.data
    )
      verify.value = true;
  } finally {
    if (context === contextVersion) busy.value = false;
  }
}
watch(
  [id, billing, page],
  () => {
    contextVersion++;
    busy.value = false;
    status.value = null;
    payments.value = [];
    success.value = "";
    partition.value = "";
    polls.value = 0;
    auto.value = true;
    void load();
  },
  { immediate: true },
);
onBeforeUnmount(() => {
  version++;
  contextVersion++;
  stop();
});
</script>
<template>
  <header v-if="!embedded" class="ui-page-heading">
    <div>
      <RouterLink class="ui-muted" :to="`/services/${id}`"
        ><ArrowLeft :size="14" />服务详情</RouterLink
      >
      <h1 class="ui-page-title">
        {{ billing ? "服务账务记录" : "重装与任务状态" }}
      </h1>
    </div>
    <button class="ui-button" :disabled="loading || busy" @click="load(true)">
      <RefreshCw :size="16" />刷新
    </button>
  </header>
  <div v-if="embedded" class="ui-actions">
    <button class="ui-button" :disabled="loading || busy" @click="load(true)">
      <RefreshCw :size="16" />{{ billing ? "刷新账务记录" : "刷新任务状态" }}
    </button>
  </div>
  <ActionFeedback :error="error" :success="success" />
  <PageState :loading="loading" :error="''" @retry="load(true)">
    <section v-if="billing && !auth.can('invoices')" class="ui-card">
      <h2>没有账单查看权限</h2>
      <p>此子账户不能查看服务账务记录。</p>
    </section>
    <section v-else-if="billing" class="ui-card">
      <p class="ui-muted">仅显示当前服务的付款和余额使用记录。</p>
      <div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>交易流水 / 账单</th>
              <th>时间</th>
              <th>类型</th>
              <th>支付方式</th>
              <th>收入</th>
              <th>退款</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in payments"
              :key="`${row.source}-${row.record_id}-${row.item_id}`"
            >
              <td>
                {{ row.trans_id || "—" }}<br /><RouterLink
                  :to="`/billing/${row.invoice_id}`"
                  >#{{ row.invoice_id }}</RouterLink
                >
              </td>
              <td>{{ date(row.pay_time) }}</td>
              <td>{{ row.type_label }}</td>
              <td>{{ row.gateway || "—" }}</td>
              <td>
                {{ currency.prefix }}{{ money(row.amount_in)
                }}{{ currency.suffix }}
              </td>
              <td>
                {{ currency.prefix }}{{ money(row.amount_out)
                }}{{ currency.suffix }}
              </td>
            </tr>
            <tr v-if="!payments.length">
              <td colspan="6" class="ui-empty">暂无服务账务记录</td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination v-model:page="page" :total="total" :limit="20" />
    </section>
    <section v-else-if="status" class="ui-card lifecycle-status">
      <div class="ui-section-heading">
        <h2>{{ status.pending ? "任务进行中" : "当前没有进行中的任务" }}</h2>
        <button
          v-if="status.pending"
          class="ui-button"
          :disabled="busy"
          @click="toggle"
        >
          {{ auto ? "暂停自动刷新" : "继续自动刷新" }}
        </button>
      </div>
      <p v-if="!auto" class="ui-muted">
        自动刷新已暂停，可手动刷新或继续刷新。
      </p>
      <template v-if="status.pending"
        ><p>{{ status.task.reinstall_msg }}</p>
        <p role="status">{{ status.task.step || "等待设备返回进度" }}</p>
        <progress
          :value="reinstallProgress(status.task.progress)"
          max="100"
          aria-label="重装进度"
        /><span>{{ reinstallProgress(status.task.progress) }}%</span></template
      >
      <p v-if="status.task.last_result">
        {{ status.task.last_result.act }}：{{ status.task.last_result.msg }}
      </p>
      <p v-if="status.task.error_msg" class="ui-error">
        {{ status.task.error_msg }}
      </p>
      <details v-if="status.can_resume">
        <summary>设备分区检查与磁盘信息</summary>
        <pre>{{
          JSON.stringify(
            {
              disk_check: status.task.disk_check,
              disk_info: status.task.disk_info,
            },
            null,
            2,
          )
        }}</pre>
      </details>
      <form
        v-if="status.can_resume && auth.can('manageproducts')"
        @submit.prevent="act('resume')"
      >
        <label class="ui-field"
          >继续安装的分区参数<textarea
            v-model="partition"
            class="ui-input"
            rows="5"
            required
            placeholder="按设备检查结果输入 JSON 分区参数"
          /><small class="ui-muted"
            >保留设备接口要求的原始 JSON
            结构；请核对上述磁盘检查信息后继续，避免误格式化。</small
          ></label
        ><button class="ui-button ui-button--primary" :disabled="busy">
          确认分区并继续重装
        </button>
      </form>
      <button
        v-if="status.can_cancel && auth.can('manageproducts')"
        class="ui-button ui-button--danger"
        :disabled="busy"
        @click="act('cancel')"
      >
        取消当前任务</button
      ><RouterLink class="ui-button" :to="`/services/${id}/reinstall`"
        >返回重装设置</RouterLink
      >
    </section> </PageState
  ><VerificationDialog
    v-if="verify"
    @close="verify = false"
    @verified="
      verify = false;
      success = '安全验证完成，请重新确认并提交操作';
    "
  />
</template>
<style scoped>
.lifecycle-status {
  display: grid;
  gap: var(--space-4);
}
.lifecycle-status progress {
  width: 100%;
  accent-color: var(--color-brand);
}
.lifecycle-status pre {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  max-height: 24rem;
  overflow: auto;
  background: var(--color-surface-subtle);
  padding: var(--space-4);
  border-radius: var(--radius-control);
}
.lifecycle-status form {
  display: grid;
  gap: var(--space-4);
}
.lifecycle-status .ui-button {
  justify-self: start;
}
</style>
