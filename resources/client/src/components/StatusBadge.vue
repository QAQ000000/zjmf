<script setup lang="ts">
import { computed } from "vue";
const props = defineProps<{ status?: unknown }>();
const states: Record<string, [string, string]> = {
  Active: ["使用中", "success"],
  Paid: ["已支付", "success"],
  Pending: ["待开通", "warning"],
  Unpaid: ["未支付", "warning"],
  Suspended: ["已暂停", "danger"],
  Cancelled: ["已取消", "neutral"],
  Deleted: ["已删除", "neutral"],
  Refunded: ["已退款", "neutral"],
  Terminated: ["已终止", "neutral"],
  Overdue: ["已逾期", "danger"],
};
const state = computed(
  () =>
    states[String(props.status)] ?? [String(props.status ?? "—"), "neutral"],
);
</script>
<template>
  <span class="ui-badge" :class="`ui-badge--${state[1]}`">{{ state[0] }}</span>
</template>
