<script setup lang="ts">
import { ref } from "vue";
import { useResource } from "@/composables/useResource";
import { money } from "@/utils/format";
import PageState from "@/components/PageState.vue";
interface Credit {
  is_open_credit_limit: number;
  credit_limit: string;
  credit_limit_balance: string;
  credit_limit_used: string;
  amount_to_be_settled: string;
  bill_generation_date: string;
  repayment_date: string;
  this_month_bill?: { id: number };
}
const { data, loading, error, reload } = useResource<{ user: Credit }>(
  ref("/credit-limit"),
);
</script>
<template>
  <h1 class="ui-page-title">信用额度</h1>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><section class="ui-card" v-if="!data?.user?.is_open_credit_limit">
      <h2>暂未开通信用额度</h2>
      <p class="ui-muted">如有需求，请联系站点财务了解开通条件。</p>
    </section>
    <section class="ui-card" v-else>
      <h2>
        可用额度
        <strong class="ui-amount">{{
          money(data.user.credit_limit_balance)
        }}</strong>
      </h2>
      <dl class="ui-description">
        <dt>总额度</dt>
        <dd>{{ money(data.user.credit_limit) }}</dd>
        <dt>已用额度</dt>
        <dd>{{ money(data.user.credit_limit_used) }}</dd>
        <dt>待结算金额</dt>
        <dd>{{ money(data.user.amount_to_be_settled) }}</dd>
        <dt>下次出账日</dt>
        <dd>{{ data.user.bill_generation_date }}</dd>
        <dt>还款日</dt>
        <dd>{{ data.user.repayment_date }}</dd>
      </dl>
      <RouterLink
        v-if="data.user.this_month_bill?.id"
        :to="`/payment/${data.user.this_month_bill.id}`"
        class="ui-button ui-button--primary"
        >偿还本月账单</RouterLink
      >
    </section></PageState
  >
</template>
