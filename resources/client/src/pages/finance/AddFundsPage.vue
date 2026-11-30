<script setup lang="ts">
import { ref } from "vue";
import { useRouter } from "vue-router";
import { useResource } from "@/composables/useResource";
import { request, errorMessage } from "@/api/http";
import { money } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
interface Funds {
  allow_recharge: number;
  credit: string;
  addfunds_minimum: string;
  addfunds_maximum: string;
  addfunds_maximum_balance: string;
  gateways: { name: string; title: string }[];
  currency: { prefix: string };
}
const router = useRouter(),
  amount = ref(""),
  payment = ref(""),
  pending = ref(false),
  failure = ref("");
const { data, loading, error, reload } = useResource<Funds>(
  ref("/funds"),
  ref({ page: 1, limit: 1 }),
);
async function submit() {
  if (pending.value || !payment.value || Number(amount.value) <= 0) return;
  pending.value = true;
  failure.value = "";
  try {
    const r = await request<{ invoice_id: number }>("/funds", {
      method: "POST",
      body: { amount: amount.value, payment: payment.value },
    });
    await router.push(`/payment/${r.data.invoice_id}`);
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    pending.value = false;
  }
}
</script>
<template>
  <h1 class="ui-page-title">账户充值</h1>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><section class="ui-card">
      <p class="ui-notice" v-if="!data?.allow_recharge">
        当前站点未开放充值，或您的账号暂不符合充值条件。
      </p>
      <form v-else @submit.prevent="submit" class="ui-form">
        <p>
          账户余额
          <strong>{{ data.currency.prefix }}{{ money(data.credit) }}</strong>
        </p>
        <label class="ui-field"
          >充值金额<input
            v-model="amount"
            type="number"
            class="ui-input"
            :min="data.addfunds_minimum"
            :max="data.addfunds_maximum"
            step="0.01"
            required
        /></label>
        <p class="ui-muted">
          单次限额 {{ data.addfunds_minimum }} –
          {{ data.addfunds_maximum }}；最高余额
          {{ data.addfunds_maximum_balance }}
        </p>
        <label class="ui-field"
          >付款方式<select v-model="payment" class="ui-input" required>
            <option value="" disabled>请选择付款方式</option>
            <option
              v-for="gateway in data.gateways"
              :key="gateway.name"
              :value="gateway.name"
            >
              {{ gateway.title }}
            </option>
          </select></label
        ><ActionFeedback :error="failure" /><button
          class="ui-button ui-button--primary"
          :disabled="pending || !amount || !payment"
        >
          {{ pending ? "正在生成账单…" : "下一步，付款" }}
        </button>
      </form>
    </section></PageState
  >
</template>
