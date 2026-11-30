<script setup lang="ts">
import { ChevronDown, ChevronRight } from "@lucide/vue";
import { ref } from "vue";
import type { ClientNavigation } from "@/utils/navigation";
defineProps<{ items: ClientNavigation[] }>();
const opened = ref<string[]>([]);
function toggle(id: string) {
  opened.value = opened.value.includes(id)
    ? opened.value.filter((item) => item !== id)
    : [...opened.value, id];
}
</script>
<template>
  <ul class="custom-navigation">
    <li v-for="item in items" :key="item.id">
      <template v-if="item.kind === 'group'"
        ><button
          type="button"
          class="client-custom-item"
          :aria-expanded="opened.includes(item.id)"
          @click="toggle(item.id)"
        >
          <span>{{ item.title }}</span
          ><component
            :is="opened.includes(item.id) ? ChevronDown : ChevronRight"
            :size="15"
            aria-hidden="true"
          /></button
        ><NavigationTree
          v-if="opened.includes(item.id)"
          :items="item.children" /></template
      ><RouterLink
        v-else-if="item.kind === 'router'"
        class="client-custom-item"
        :to="item.to"
        >{{ item.title }}</RouterLink
      ><a
        v-else
        class="client-custom-item"
        :href="item.to"
        rel="noopener noreferrer"
        >{{ item.title }}</a
      >
    </li>
  </ul>
</template>
<style scoped>
.custom-navigation {
  list-style: none;
  margin: 0;
  padding: 0;
}
.custom-navigation .custom-navigation {
  margin-left: var(--space-4);
  padding-left: var(--space-2);
  border-left: 1px solid var(--color-border);
}
.client-custom-item {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
  padding: 11px var(--space-4);
  margin: 2px 0;
  border: 0;
  background: transparent;
  border-radius: var(--radius-control);
  color: var(--color-text);
  font-size: var(--font-size-sm);
  text-align: left;
}
.client-custom-item:hover {
  color: var(--color-brand);
  background: var(--color-surface);
}
.client-custom-item.router-link-active {
  color: var(--color-brand);
  background: var(--color-brand-subtle);
}
</style>
