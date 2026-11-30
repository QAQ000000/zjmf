<script setup lang="ts">
import { computed, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useResource } from "@/composables/useResource";
import { errorMessage, request } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { useCheckoutStore } from "@/stores/checkout";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
import { money } from "@/utils/format";
interface Cycle {
  billingcycle: string;
  billingcycle_zh: string;
  amount: string;
  price?: string;
  saleproducts?: string | number;
}
const route = useRoute(),
  router = useRouter(),
  auth = useAuthStore(),
  checkoutStore = useCheckoutStore(),
  id = computed(() => route.params.id),
  selected = ref(""),
  pending = ref(false),
  failure = ref("");
const { data, loading, error, reload } = useResource<{
  cycle: Cycle[];
  host: { domain: string; billingcycle: string; amount: string };
}>(computed(() => `/hosts/${id.value}/renew`));
async function submit() {
  if (!selected.value || pending.value) return;
  pending.value = true;
  failure.value = "";
  try {
    const r = await request<{ invoiceid?: number; invoice_id?: number }>(
      `/hosts/${id.value}/renew`,
      { method: "POST", body: { billingcycle: selected.value } },
    );
    checkoutStore.capture(r.data, r.status);
    const invoice = checkoutStore.receipt?.invoiceId;
    if (invoice)
      await router.push(
        auth.can("invoices") ? `/payment/${invoice}` : "/checkout/complete",
      );
    else await router.push(`/services/${id.value}`);
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    pending.value = false;
  }
}
</script>
<template>
  <h1 class="ui-page-title">产品续费</h1>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><form class="ui-card" @submit.prevent="submit">
      <h2>{{ data?.host.domain || `服务 #${id}` }}</h2>
      <div class="ui-choice-grid">
        <label
          v-for="cycle in data?.cycle ?? []"
          :key="cycle.billingcycle"
          class="ui-choice"
          :class="{ selected: selected === cycle.billingcycle }"
          ><input
            type="radio"
            v-model="selected"
            :value="cycle.billingcycle"
            name="renew-cycle"
            required
          /><span>{{ cycle.billingcycle_zh || cycle.billingcycle }}</span
          ><strong
            >{{ auth.bootstrap?.currency?.prefix
            }}{{
              money(
                Number(cycle.amount ?? cycle.price) -
                  Number(cycle.saleproducts ?? 0),
              )
            }}</strong
          ></label
        >
      </div>
      <ActionFeedback :error="failure" />
      <p class="ui-muted">费用以服务器确认结果为准。提交后生成续费账单。</p>
      <button
        class="ui-button ui-button--primary"
        :disabled="pending || !selected"
      >
        {{ pending ? "正在生成账单…" : "确认续费" }}
      </button>
    </form></PageState
  >
</template>
