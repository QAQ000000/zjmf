<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { ArrowLeftRight, Check, Plus, Search, X } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import Pagination from "@/components/Pagination.vue";
import { date } from "@/utils/format";
interface Transfer {
  id: number;
  host_id: number;
  product_name: string;
  domain: string;
  dedicatedip: string;
  sender: string;
  receiver: string;
  remarks: string;
  direction: "outgoing" | "incoming";
  status: number;
  create_time: number;
}
interface Host {
  id: number;
  product_name: string;
  domain: string;
  dedicatedip: string;
}
const route = useRoute();
const direction = ref("all");
const page = ref(1);
const query = computed(() => ({
  direction: direction.value,
  page: page.value,
  limit: 20,
}));
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<{ list: Transfer[]; total: number }>(ref("/transfers"), query);
const creating = ref(Boolean(route.query.host_id));
const hosts = ref<Host[]>([]);
const hostsLoading = ref(false);
const host = ref(Number(route.query.host_id) || 0);
const account = ref("");
const recipient = ref<{ id: number; username: string } | null>(null);
const remarks = ref("");
const busy = ref(false);
const error = ref("");
const success = ref("");
const statuses: Record<number, string> = {
  0: "待接收",
  1: "已完成",
  2: "已拒绝",
  3: "已过期",
};
watch(direction, () => {
  page.value = 1;
});
watch(account, () => {
  recipient.value = null;
});
async function loadOptions() {
  hostsLoading.value = true;
  error.value = "";
  try {
    const result = await request<{ hosts: Host[] }>("/transfers/options");
    hosts.value = result.data.hosts;
    if (!hosts.value.some((item) => item.id === host.value)) host.value = 0;
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    hostsLoading.value = false;
  }
}
watch(
  creating,
  (open) => {
    if (open) void loadOptions();
  },
  { immediate: true },
);
async function lookup() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  recipient.value = null;
  try {
    const result = await request<{ id: number; username: string }>(
      "/transfers/recipient",
      { method: "POST", body: { account: account.value.trim() } },
    );
    recipient.value = result.data;
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function create() {
  if (busy.value || !recipient.value || !host.value) return;
  const hostId=host.value,recipientId=recipient.value.id;
  if (
    !(await confirmAction({title:"转移产品所有权",message:`确认将所选产品转移给 ${recipient.value.username}（#${recipient.value.id}）？`,detail:`服务 #${host.value}。转移完成后，当前账号将失去该服务的管理权限。`,confirmLabel:"确认申请转移",tone:"danger"}))
  )
    return;
  if(busy.value||hostId!==host.value||recipientId!==recipient.value?.id)return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await request("/transfers", {
      method: "POST",
      body: {
        host_id: hostId,
        transfer_uid: recipientId,
        remarks: remarks.value,
      },
    });
    success.value = "转移申请已提交，等待对方接收";
    creating.value = false;
    remarks.value = "";
    account.value = "";
    recipient.value = null;
    await reload();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function action(row: Transfer, kind: "accept" | "refuse" | "cancel") {
  if (busy.value) return;
  const label = {
    accept: "接收此产品",
    refuse: "拒绝此转移",
    cancel: "取消此转移申请",
  }[kind];
  if (!(await confirmAction({title:label,message:`确认${label}？`,detail:`申请 #${row.id}，服务：${row.product_name || row.domain || `#${row.host_id}`}。${kind === "accept" ? "接收后服务所有权将转入当前账号。" : "此操作将终止当前转移申请。"}`,confirmLabel:"确认操作",tone:kind === "accept" ? "warning" : "danger"}))) return;
  if(busy.value)return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await request(`/transfers/${row.id}/${kind}`, { method: "POST" });
    success.value = "操作成功";
    await reload();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>产品转移</h1>
        <p>在站内账号间转出或接收符合条件的产品</p>
      </div>
      <button class="ui-button ui-button-primary" @click="creating = !creating">
        <Plus :size="17" aria-hidden="true" />发起产品转移
      </button>
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    />
    <section v-if="creating" class="ui-card">
      <h2>转出产品</h2>
      <p class="ui-description">
        仅支持已激活、预付费且非试用、非按小时或按天计费的产品。
      </p>
      <form class="ui-form transfer-form" @submit.prevent="create">
        <div class="ui-field">
          <label for="transfer-host">转移产品</label
          ><select
            id="transfer-host"
            v-model="host"
            class="ui-select"
            required
            :disabled="hostsLoading"
          >
            <option :value="0">
              {{ hostsLoading ? "正在加载…" : "请选择产品" }}
            </option>
            <option v-for="item in hosts" :key="item.id" :value="item.id">
              {{ item.product_name }} #{{ item.id }}
              {{ item.dedicatedip || item.domain }}
            </option></select
          ><small v-if="!hostsLoading && !hosts.length"
            >当前没有符合转移条件的产品。</small
          >
        </div>
        <div class="ui-field">
          <label for="transfer-recipient">接收方邮箱或手机号</label>
          <div class="auth-code-row">
            <input
              id="transfer-recipient"
              v-model="account"
              class="ui-input"
              required
              placeholder="请输入完整邮箱或手机号码"
              autocomplete="off"
            /><button
              class="ui-button"
              type="button"
              :disabled="busy || !account.trim()"
              @click="lookup"
            >
              <Search :size="16" aria-hidden="true" />查找账号
            </button>
          </div>
          <p v-if="recipient" class="ui-notice ui-notice--info">
            接收账号：{{ recipient.username }}（#{{ recipient.id }}）
          </p>
        </div>
        <div class="ui-field">
          <label for="transfer-remarks">转移备注</label
          ><textarea
            id="transfer-remarks"
            v-model="remarks"
            class="ui-textarea"
            required
            maxlength="255"
          />
        </div>
        <div class="ui-actions">
          <button
            class="ui-button ui-button-primary"
            type="submit"
            :disabled="busy || !recipient || !host"
          >
            <ArrowLeftRight :size="16" aria-hidden="true" />确认发起转移</button
          ><button class="ui-button" type="button" @click="creating = false">
            取消
          </button>
        </div>
      </form>
    </section>
    <section class="ui-card">
      <div class="ui-tabs" role="tablist" aria-label="转移方向">
        <button
          v-for="item in [
            { id: 'all', label: '全部记录' },
            { id: 'outgoing', label: '转出记录' },
            { id: 'incoming', label: '转入记录' },
          ]"
          :key="item.id"
          class="ui-tab"
          role="tab"
          :aria-selected="direction === item.id"
          @click="direction = item.id"
        >
          {{ item.label }}
        </button>
      </div>
      <PageState
        :loading="loading"
        :error="loadError"
        :empty="!data?.list.length"
        @retry="reload"
        ><div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>产品</th>
                <th>方向</th>
                <th>转出 / 接收账号</th>
                <th>备注</th>
                <th>状态</th>
                <th>发起时间</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data?.list" :key="row.id">
                <td>
                  {{ row.product_name }} #{{ row.host_id
                  }}<small class="ui-block ui-muted">{{
                    row.dedicatedip || row.domain
                  }}</small>
                </td>
                <td>{{ row.direction === "outgoing" ? "转出" : "转入" }}</td>
                <td>{{ row.sender }} → {{ row.receiver }}</td>
                <td class="transfer-remarks">{{ row.remarks }}</td>
                <td>
                  <span class="ui-badge">{{
                    statuses[Number(row.status)] || "待处理"
                  }}</span>
                </td>
                <td>{{ date(row.create_time) }}</td>
                <td>
                  <div v-if="Number(row.status) === 0" class="ui-inline">
                    <template v-if="row.direction === 'incoming'"
                      ><button
                        class="ui-button ui-button-small"
                        :disabled="busy"
                        @click="action(row, 'accept')"
                      >
                        <Check :size="15" aria-hidden="true" />接收</button
                      ><button
                        class="ui-button ui-button-small"
                        :disabled="busy"
                        @click="action(row, 'refuse')"
                      >
                        <X :size="15" aria-hidden="true" />拒绝
                      </button></template
                    ><button
                      v-else
                      class="ui-button ui-button-small"
                      :disabled="busy"
                      @click="action(row, 'cancel')"
                    >
                      取消申请
                    </button>
                  </div>
                  <span v-else>—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination
          v-model:page="page"
          :limit="20"
          :total="Number(data?.total || 0)"
      /></PageState>
    </section>
  </div>
</template>
<style scoped>
.transfer-form {
  max-width: 680px;
  margin-top: var(--space-5);
}
.transfer-remarks {
  min-width: 150px;
  max-width: 300px;
  white-space: normal;
  overflow-wrap: anywhere;
}
</style>
