<script setup lang="ts">
import { CheckCircle2, ReceiptText, Server } from "@lucide/vue";
import { useCheckoutStore } from "@/stores/checkout";
import { useAuthStore } from "@/stores/auth";
const checkout = useCheckoutStore(),
  auth = useAuthStore();
</script>
<template>
  <section class="ui-card checkout-complete">
    <CheckCircle2 :size="52" />
    <h1>
      {{
        checkout.receipt
          ? checkout.receipt.completed
            ? "订购完成"
            : "订单已提交"
          : "查看您的订单"
      }}
    </h1>
    <template v-if="checkout.receipt"
      ><p v-if="checkout.receipt.invoiceId">
        订单账单 #{{ checkout.receipt.invoiceId }}
      </p>
      <p
        v-if="!auth.can('invoices') && !checkout.receipt.completed"
        class="ui-muted"
      >
        当前联系人没有账单支付权限，请联系主账号完成付款。
      </p>
      <p v-if="checkout.receipt.completed" class="ui-muted">
        产品将按站点开通流程处理，可在产品与服务中查看进度。
      </p>
      <div class="ui-actions">
        <RouterLink
          v-if="checkout.receipt.invoiceId && auth.can('invoices')"
          :to="`/payment/${checkout.receipt.invoiceId}`"
          class="ui-button ui-button--primary"
          ><ReceiptText :size="16" />查看账单</RouterLink
        ><RouterLink
          v-if="auth.can('products')"
          to="/services"
          class="ui-button"
          ><Server :size="16" />查看产品 / 服务</RouterLink
        >
      </div></template
    >
    <p v-else class="ui-muted">
      订单摘要仅保留在本次页面会话中，请在账单或产品列表中查看最新状态。
    </p>
    <RouterLink to="/catalog" class="ui-button">继续选购</RouterLink>
  </section>
</template>
<style scoped>
.checkout-complete {
  display: grid;
  justify-items: center;
  text-align: center;
  gap: var(--space-5);
  padding: var(--space-8);
}
.checkout-complete > svg {
  color: var(--color-success);
}
</style>
