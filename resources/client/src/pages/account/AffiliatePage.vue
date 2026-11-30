<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { Copy, Gift, Wallet } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import Pagination from "@/components/Pagination.vue";
import { date, money, safeUrl } from "@/utils/format";
interface Affiliate {
  id?: number;
  url?: string;
  balance?: string;
  audited_balance?: string;
  withdrawn?: string;
  withdrawing?: string;
  sum?: string;
  visitors?: number;
  registcount?: number;
  affiliate_withdraw?: number;
  prefix?: string;
  commission?: {
    name: string;
    description: string;
    type: string;
    commission: string;
  }[];
}
interface RecordRow {
  id: number;
  create_time: number;
  type: string;
  status: string;
  num?: string;
  commission?: string;
  username?: string;
  email?: string;
  phonenumber?: string;
  reason?: string;
  description?: string;
  paid_time?: number;
}
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<Affiliate>(ref("/affiliates"));
const tab = ref("record");
const page = ref(1);
const amount = ref("");
const busy = ref(false);
const error = ref("");
const success = ref("");
const query = computed(() => ({ page: page.value, limit: 20 }));
const recordPath = computed(() => `/affiliates/${tab.value}`);
const recordData = ref<{
  record?: RecordRow[];
  user?: RecordRow[];
  total: number;
} | null>(null);
const recordLoading = ref(false);
const recordError = ref("");
const rows = computed(
  () => recordData.value?.record ?? recordData.value?.user ?? [],
);
let recordController: AbortController | undefined;
let recordVersion = 0;
async function reloadRecords() {
  recordController?.abort();
  recordController = new AbortController();
  const version = ++recordVersion;
  recordData.value = null;
  if (!data.value?.id) return;
  recordLoading.value = true;
  recordError.value = "";
  try {
    const result = await request<{
      record?: RecordRow[];
      user?: RecordRow[];
      total: number;
    }>(recordPath.value, {
      query: query.value,
      signal: recordController.signal,
    });
    if (version === recordVersion) recordData.value = result.data;
  } catch (failure) {
    if (
      version === recordVersion &&
      !(failure instanceof DOMException && failure.name === "AbortError")
    )
      recordError.value = errorMessage(failure);
  } finally {
    if (version === recordVersion) recordLoading.value = false;
  }
}
watch([() => data.value?.id, recordPath, query], reloadRecords, { deep: true });
onBeforeUnmount(() => {
  recordVersion++;
  recordController?.abort();
});
watch(tab, () => {
  page.value = 1;
});
async function action(kind: "activate" | "withdraw" | "copy") {
  const withdrawalAmount=amount.value;
  if (busy.value) return;
  if (kind === "withdraw" && !(await confirmAction({title:"申请推广佣金提现",message:`确认申请提现 ${amount.value}？`,detail:"本次申请提交后将进入审核流程，可在提现记录中查看状态。",confirmLabel:"提交提现申请",tone:"warning"})))
    return;
  if(busy.value||(kind==="withdraw"&&withdrawalAmount!==amount.value))return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    if (kind === "copy") {
      await navigator.clipboard.writeText(safeUrl(data.value?.url));
      success.value = "推广链接已复制";
    } else {
      await request(
        kind === "activate" ? "/affiliates" : "/affiliates/withdraw",
        {
          method: kind === "activate" ? "PUT" : "POST",
          body: kind === "withdraw" ? { num: withdrawalAmount } : {},
        },
      );
      success.value =
        kind === "activate" ? "推广计划已激活" : "提现申请已提交，等待审核";
      amount.value = "";
      await reload();
      await reloadRecords();
    }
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
        <h1>推广联盟</h1>
        <p>分享您的推广链接，查看返佣与提现进度</p>
      </div>
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    /><PageState :loading="loading" :error="loadError" @retry="reload"
      ><section v-if="!data?.id" class="ui-card affiliate-activation">
        <Gift :size="42" aria-hidden="true" />
        <h2>加入推广计划</h2>
        <p class="ui-muted">
          激活后获取专属推广链接，符合规则的订单将产生佣金。
        </p>
        <button
          class="ui-button ui-button-primary"
          :disabled="busy"
          @click="action('activate')"
        >
          激活推广计划
        </button>
      </section>
      <template v-else
        ><div class="ui-grid">
          <section class="ui-card">
            <p class="ui-muted">可提现佣金</p>
            <p class="ui-amount">{{ data.prefix }}{{ money(data.balance) }}</p>
          </section>
          <section class="ui-card">
            <p class="ui-muted">提现处理中</p>
            <p class="ui-amount">
              {{ data.prefix }}{{ money(data.withdrawing) }}
            </p>
          </section>
          <section class="ui-card">
            <p class="ui-muted">累计提现</p>
            <p class="ui-amount">
              {{ data.prefix }}{{ money(data.withdrawn) }}
            </p>
          </section>
          <section class="ui-card">
            <p class="ui-muted">推广注册</p>
            <p class="ui-amount">{{ data.registcount || 0 }}</p>
          </section>
        </div>
        <section class="ui-card">
          <div class="ui-form-grid">
            <div class="ui-field">
              <label for="affiliate-url">专属推广链接</label>
              <div class="auth-code-row">
                <input
                  id="affiliate-url"
                  class="ui-input"
                  :value="safeUrl(data.url)"
                  readonly
                /><button
                  class="ui-button"
                  :disabled="busy"
                  aria-label="复制推广链接"
                  @click="action('copy')"
                >
                  <Copy :size="17" aria-hidden="true" />
                </button>
              </div>
            </div>
            <form class="ui-field" @submit.prevent="action('withdraw')">
              <label for="affiliate-amount">申请提现</label>
              <div class="auth-code-row">
                <input
                  id="affiliate-amount"
                  v-model="amount"
                  class="ui-input"
                  type="number"
                  step="0.01"
                  :min="Math.max(0.01, Number(data.affiliate_withdraw || 0))"
                  :max="Number(data.balance || 0)"
                  required
                  placeholder="提现金额"
                /><button
                  class="ui-button ui-button-primary"
                  :disabled="busy"
                  type="submit"
                >
                  <Wallet :size="16" aria-hidden="true" />申请提现
                </button>
              </div>
              <small
                >最低提现 {{ data.prefix
                }}{{ money(data.affiliate_withdraw) }}</small
              >
            </form>
          </div>
          <div class="ui-grid">
            <article
              v-for="item in data.commission"
              :key="item.name"
              class="affiliate-rule"
            >
              <h3>{{ item.name }} · {{ item.commission }}</h3>
              <p class="ui-description">{{ item.description }}</p>
            </article>
          </div>
        </section></template
      ></PageState
    >
    <section v-if="data?.id" class="ui-card">
      <div class="ui-tabs" role="tablist" aria-label="推广记录">
        <button
          v-for="item in [
            { id: 'record', label: '返佣记录' },
            { id: 'user', label: '推荐用户' },
            { id: 'withdraw_record', label: '提现记录' },
          ]"
          :key="item.id"
          class="ui-tab"
          role="tab"
          :aria-selected="tab === item.id"
          @click="tab = item.id"
        >
          {{ item.label }}
        </button>
      </div>
      <PageState
        :loading="recordLoading"
        :error="recordError"
        :empty="!rows.length"
        @retry="reloadRecords"
        ><div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>编号</th>
                <th>{{ tab === "user" ? "用户" : "类型" }}</th>
                <th>{{ tab === "user" ? "邮箱 / 手机" : "金额 / 佣金" }}</th>
                <th>状态 / 备注</th>
                <th>时间</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.id">
                <td>#{{ row.id }}</td>
                <td>{{ tab === "user" ? row.username : row.type }}</td>
                <td>
                  {{
                    tab === "user"
                      ? `${row.email || "—"} / ${row.phonenumber || "—"}`
                      : money(row.num ?? row.commission)
                  }}
                </td>
                <td>{{ row.reason || row.status || "—" }}</td>
                <td>{{ date(row.create_time || row.paid_time) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination
          v-model:page="page"
          :limit="20"
          :total="Number(recordData?.total || 0)"
      /></PageState>
    </section>
  </div>
</template>
<style scoped>
.affiliate-activation {
  display: grid;
  gap: var(--space-5);
  justify-items: center;
  text-align: center;
  padding: var(--space-8);
}
.affiliate-activation > svg {
  color: var(--color-brand);
}
.affiliate-rule {
  margin-top: var(--space-5);
}
</style>
