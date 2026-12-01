<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { ArrowLeft, ArrowRight } from "@lucide/vue";
import { request, errorMessage } from "@/api/http";
import type { ConfigOption } from "@/api/commerce";
import { isQuantity, optionChoices, money } from "@/modules/commerce/safety";
import { useAuthStore } from "@/stores/auth";
import { useCheckoutStore } from "@/stores/checkout";
import ActionFeedback from "@/components/ActionFeedback.vue";
import PageState from "@/components/PageState.vue";
import RichText from "@/components/RichText.vue";
interface Candidate extends ConfigOption {
  subid: number;
  qty: number;
  son?: Candidate[];
  checkSubId?: number;
}
interface ProductChoice {
  pid: number;
  host: string;
  description?: string;
  cycle: { billingcycle: string; price: string; setup_fee: string }[];
}
interface UpgradePageData {
  host: Candidate[] | ProductChoice[];
  old_host?: { host: string; domain: string };
  currency?: { prefix?: string; suffix?: string; id: number };
}
interface UpgradeQuote {
  amount_total?: string;
  total?: string;
  amount_due?: string;
  amount?: string;
  currency?: { prefix?: string; suffix?: string; id: number };
  name?: string;
  host?: unknown;
  [key: string]: unknown;
}
const route = useRoute(),
  router = useRouter(),
  auth = useAuthStore(),
  checkoutStore = useCheckoutStore();
const hostId = computed(() => String(route.params.id)),
  mode = ref<"configuration" | "product">(
    route.query.mode === "product" ? "product" : "configuration",
  );
const data = ref<UpgradePageData | null>(null),
  quote = ref<UpgradeQuote | null>(null),
  loading = ref(false),
  busy = ref(false),
  error = ref(""),
  success = ref("");
const values = ref<Record<string, string | number>>({}),
  product = ref(0),
  cycle = ref(""),
  promotion = ref("");
const path = computed(
  () =>
    `/hosts/${hostId.value}/actions/${mode.value === "configuration" ? "upgradeconfig" : "upgrade"}`,
);
function flatten(rows: Candidate[]): Candidate[] {
  return rows.flatMap((row) => [row, ...flatten(Object.values(row.son ?? {}))]);
}
const options = computed(() =>
  mode.value === "configuration"
    ? flatten((data.value?.host ?? []) as Candidate[])
    : [],
);
const products = computed(() =>
  mode.value === "product" ? ((data.value?.host as ProductChoice[]) ?? []) : [],
);
const selectedProduct = computed(() =>
  products.value.find((item) => item.pid === product.value),
);
const total = computed(
  () =>
    quote.value?.amount_total ??
    quote.value?.total ??
    quote.value?.amount_due ??
    quote.value?.amount,
);
function payload() {
  return mode.value === "configuration"
    ? { configoption: values.value, currencyid: data.value?.currency?.id ?? 0 }
    : {
        product_id: product.value,
        billingcycle: cycle.value,
        currencyid: data.value?.currency?.id ?? 0,
        promo_code: promotion.value,
      };
}
async function load() {
  data.value = null;
  quote.value = null;
  error.value = "";
  success.value = "";
  loading.value = true;
  try {
    data.value = (
      await request<UpgradePageData>(path.value, {
        query: { currencyid: auth.bootstrap?.currency?.id ?? 0 },
      })
    ).data;
    values.value = Object.fromEntries(
      options.value.map((option) => [
        option.id,
        isQuantity(option)
          ? option.qty
          : (option.checkSubId ?? option.subid ?? ""),
      ]),
    );
    product.value = products.value[0]?.pid ?? 0;
    cycle.value = selectedProduct.value?.cycle[0]?.billingcycle ?? "";
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    loading.value = false;
  }
}
async function calculate() {
  if (busy.value || !auth.can("orders")) return;
  busy.value = true;
  error.value = "";
  quote.value = null;
  try {
    quote.value = (
      await request<UpgradeQuote>(path.value, {
        method: "POST",
        body: payload(),
      })
    ).data;
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function checkout() {
  const originalHost=hostId.value,originalMode=mode.value;
  if (
    busy.value ||
    !quote.value ||
    !auth.can("orders") ||
    !(await confirmAction({title:"创建升降级订单",message:"确认按当前配置生成升降级订单？",detail:`服务 #${hostId.value}。将按当前选择和服务器最新报价生成升降级订单，请核对配置与费用。`,confirmLabel:"创建订单",tone:"warning"}))
  )
    return;
  if(originalHost!==hostId.value||originalMode!==mode.value||busy.value||!quote.value||!auth.can("orders"))return;
  busy.value = true;
  error.value = "";
  try {
    // Refresh the server's quote cache with exactly this form before checkout; no stale local quote is reused.
    await request<UpgradeQuote>(path.value, {
      method: "POST",
      body: payload(),
    });
    const result = await request<{ invoiceid?: number }>(
      `${path.value}/checkout`,
      { method: "POST", body: { payment: "" } },
    );
    checkoutStore.capture(result.data, result.status);
    if (checkoutStore.receipt?.invoiceId)
      await router.push(
        auth.can("invoices")
          ? `/payment/${checkoutStore.receipt.invoiceId}`
          : "/checkout/complete",
      );
    else {
      quote.value = null;
      success.value =
        typeof result.msg === "string"
          ? result.msg
          : "升降级订单已处理，请查看服务状态";
    }
  } catch (failure) {
    error.value = errorMessage(failure);
    quote.value = null;
  } finally {
    busy.value = false;
  }
}
watch([hostId, mode], load, { immediate: true });
watch(
  [values, product, cycle, promotion],
  () => {
    quote.value = null;
  },
  { deep: true },
);
watch(product, () => {
  cycle.value = selectedProduct.value?.cycle[0]?.billingcycle ?? "";
});
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <RouterLink :to="`/services/${hostId}`" class="ui-muted"
        ><ArrowLeft :size="14" /> 服务详情</RouterLink
      >
      <h1 class="ui-page-title">产品升降级</h1>
      <p class="ui-muted">
        选择需要变更的产品或配置，服务端将按剩余周期核算差价。
      </p>
    </div>
  </header>
  <div class="ui-tabs ui-card">
    <button
      class="ui-tab" :class="{ active: mode === 'configuration' }"
      :disabled="busy"
      @click="mode = 'configuration'"
    >
      配置升降级</button
    ><button
      class="ui-tab" :class="{ active: mode === 'product' }"
      :disabled="busy"
      @click="mode = 'product'"
    >
      产品升降级
    </button>
  </div>
  <ActionFeedback :error="error" :success="success" />
  <PageState :loading="loading" :error="''" @retry="load"
    ><form v-if="data" class="ui-card upgrade-form" @submit.prevent="calculate">
      <h2>{{ data.old_host?.host || "选择新的配置" }}</h2>
      <p v-if="data.old_host?.domain" class="ui-muted">
        {{ data.old_host.domain }}
      </p>
      <template v-if="mode === 'configuration'"
        ><label v-for="option in options" :key="option.id" class="ui-field"
          ><span
            >{{ option.option_name }}
            <small class="ui-muted"
              >当前：{{ option.suboption_name || option.qty }}</small
            ></span
          ><input
            v-if="isQuantity(option)"
            v-model.number="values[option.id]"
            class="ui-input"
            type="number"
            :min="option.qty_minimum ?? 0"
            :max="option.qty_maximum || undefined"
            :disabled="busy"
            required
          /><label v-else-if="Number(option.option_type) === 3" class="ui-check"
            ><input
              v-model="values[option.id]"
              type="checkbox"
              :true-value="optionChoices(option)[0]?.id ?? ''"
              :false-value="0"
              :disabled="busy"
            />
            开启</label
          ><select
            v-else
            v-model="values[option.id]"
            class="ui-input"
            :disabled="busy"
            required
          >
            <option
              v-for="choice in optionChoices(option)"
              :key="choice.id"
              :value="choice.id"
            >
              {{ choice.label }}
            </option>
          </select></label
        >
        <p v-if="!options.length" class="ui-muted">
          此服务当前没有可升降级的配置项。
        </p></template
      >
      <template v-else
        ><div class="ui-choice-grid">
          <label
            v-for="item in products"
            :key="item.pid"
            :class="['ui-choice', { selected: product === item.pid }]"
            ><input
              v-model="product"
              type="radio"
              name="upgrade-product"
              :value="item.pid"
              :disabled="busy" /><strong>{{ item.host }}</strong
            ><RichText v-if="item.description" :html="item.description"
          /></label>
        </div>
        <label v-if="selectedProduct" class="ui-field"
          >付款周期<select
            v-model="cycle"
            class="ui-input"
            required
            :disabled="busy"
          >
            <option
              v-for="item in selectedProduct.cycle"
              :key="item.billingcycle"
              :value="item.billingcycle"
            >
              {{ item.billingcycle }} ·
              {{
                money(
                  Number(item.price) + Number(item.setup_fee),
                  data.currency,
                )
              }}
            </option>
          </select></label
        ><label class="ui-field"
          >优惠码（选填）<input
            v-model="promotion"
            class="ui-input"
            maxlength="128"
            :disabled="busy"
        /></label>
        <p v-if="!products.length" class="ui-muted">
          此服务暂无可迁移的商品方案。
        </p></template
      >
      <div class="ui-actions" v-if="auth.can('orders')">
        <button
          class="ui-button"
          :disabled="
            busy ||
            (!options.length && mode === 'configuration') ||
            (!cycle && mode === 'product')
          "
        >
          {{ busy ? "正在处理…" : "计算差价" }}</button
        ><button
          v-if="quote && total !== undefined"
          type="button"
          class="ui-button ui-button--primary"
          :disabled="busy"
          @click="checkout"
        >
          确认升降级 <ArrowRight :size="15" />
        </button>
      </div>
      <div v-if="quote" class="upgrade-quote">
        <p>本次应付差价</p>
        <strong v-if="total !== undefined">{{
          money(total, quote.currency ?? data.currency)
        }}</strong>
        <p v-else class="ui-error">接口未返回可核验的总价，请联系支持。</p>
        <p class="ui-muted">
          降级余额退回、原账单处理与实际执行状态以服务端结果为准。
        </p>
      </div>
    </form></PageState
  >
</template>
<style scoped>
.upgrade-form {
  margin-top: var(--space-6);
}
.upgrade-form > .ui-field {
  max-width: 40rem;
  margin-bottom: var(--space-5);
}
.upgrade-form .ui-tabs {
  margin-bottom: var(--space-6);
}
.upgrade-quote {
  margin-top: var(--space-6);
  padding-top: var(--space-5);
  border-top: 1px solid var(--color-border);
}
.upgrade-quote > strong {
  color: var(--color-brand);
  font-size: 1.7rem;
}
.ui-field small {
  display: block;
  font-size: 0.75rem;
  font-weight: 400;
}
.upgrade-form .ui-choice-grid {
  margin-bottom: var(--space-6);
}
</style>
