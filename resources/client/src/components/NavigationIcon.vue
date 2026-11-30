<script setup lang="ts">
import { computed, type Component } from "vue";
import {
  House,
  Server,
  Wallet,
  CreditCard,
  ShoppingCart,
  ShoppingBag,
  LifeBuoy,
  UserRound,
  ShieldCheck,
  FileText,
  BookOpen,
  Bell,
  Download,
  KeyRound,
  Gift,
  Package,
  Folder,
  ScrollText,
  Users,
} from "@lucide/vue";
const props = withDefaults(defineProps<{ name?: string; size?: number }>(), {
  name: "",
  size: 18,
});
const icon = computed(() => {
  const value = props.name.toLowerCase();
  const mappings: Array<[RegExp, Component]> = [
    [/home|dashboard|desktop|customize/, House],
    [/server|cloud|service|product/, Server],
    [/wallet|balance|money|dollar/, Wallet],
    [/card|credit|billing|receipt/, CreditCard],
    [/cart/, ShoppingCart],
    [/shop|store|catalog/, ShoppingBag],
    [/support|headset|ticket/, LifeBuoy],
    [/users|contact/, Users],
    [/user|profile/, UserRound],
    [/shield|security|certifi/, ShieldCheck],
    [/book|help/, BookOpen],
    [/bell|message/, Bell],
    [/download/, Download],
    [/key|api/, KeyRound],
    [/gift|affiliate/, Gift],
    [/package|transfer/, Package],
    [/scroll|log|transaction/, ScrollText],
    [/file|contract|invoice/, FileText],
  ];
  const match = mappings.find(([pattern]) => pattern.test(value));
  return match?.[1] ?? Folder;
});
</script>
<template>
  <component
    :is="icon"
    :size="size"
    aria-hidden="true"
    class="client-navigation-icon"
  />
</template>
