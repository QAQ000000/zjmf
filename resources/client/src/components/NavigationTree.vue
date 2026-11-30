<script setup lang="ts">
import { ChevronDown, ChevronRight } from "@lucide/vue";
import { ref, watch } from "vue";
import { useRoute } from "vue-router";
import NavigationIcon from "@/components/NavigationIcon.vue";
import type { ClientNavigation } from "@/utils/navigation";
const props = withDefaults(
  defineProps<{ items: ClientNavigation[]; collapsed?: boolean }>(),
  { collapsed: false },
);
const route = useRoute();
const opened = ref<string[]>([]);
function active(item: ClientNavigation): boolean {
  if (item.kind === "group") return item.children.some(active);
  if (item.kind !== "router") return false;
  const url = new URL(item.to, "https://navigation.invalid");
  if (route.path !== url.pathname && !route.path.startsWith(`${url.pathname}/`))
    return false;
  return [...url.searchParams].every(
    ([key, value]) => String(route.query[key] ?? "") === value,
  );
}
watch(
  [() => route.fullPath, () => props.items],
  () => {
    for (const item of props.items)
      if (
        item.kind === "group" &&
        active(item) &&
        !opened.value.includes(item.id)
      )
        opened.value.push(item.id);
  },
  { immediate: true, deep: true },
);
function toggle(id: string) {
  opened.value = opened.value.includes(id)
    ? opened.value.filter((item) => item !== id)
    : [...opened.value, id];
}
</script>
<template>
  <ul :class="['custom-navigation', { 'is-collapsed': collapsed }]">
    <li
      v-for="item in items"
      :key="item.id"
      :class="{
        'has-children': item.kind === 'group',
        'is-active': active(item),
      }"
    >
      <template v-if="item.kind === 'group'">
        <button
          type="button"
          class="client-custom-item"
          :aria-expanded="opened.includes(item.id)"
          :title="collapsed ? item.title : undefined"
          @click="toggle(item.id)"
        >
          <NavigationIcon :name="item.icon" /><span class="navigation-label">{{
            item.title
          }}</span>
          <span v-if="item.tag" class="navigation-tag">{{ item.tag }}</span>
          <component
            :is="opened.includes(item.id) ? ChevronDown : ChevronRight"
            class="navigation-arrow"
            :size="15"
            aria-hidden="true"
          />
        </button>
        <div
          v-if="opened.includes(item.id) || collapsed"
          class="navigation-children"
        >
          <NavigationTree :items="item.children" />
        </div>
      </template>
      <RouterLink
        v-else-if="item.kind === 'router'"
        class="client-custom-item"
        :class="{ 'is-active': active(item) }"
        :to="item.to"
        :title="collapsed ? item.title : undefined"
      >
        <NavigationIcon :name="item.icon" /><span class="navigation-label">{{
          item.title
        }}</span
        ><span v-if="item.tag" class="navigation-tag">{{ item.tag }}</span>
      </RouterLink>
      <a
        v-else
        class="client-custom-item"
        :href="item.to"
        rel="noopener noreferrer"
        :title="collapsed ? item.title : undefined"
      >
        <NavigationIcon :name="item.icon" /><span class="navigation-label">{{
          item.title
        }}</span
        ><span v-if="item.tag" class="navigation-tag">{{ item.tag }}</span>
      </a>
    </li>
  </ul>
</template>
<style scoped>
.custom-navigation {
  list-style: none;
  margin: 0;
  padding: 0;
}
.custom-navigation li {
  position: relative;
}
.navigation-children .custom-navigation {
  padding: 0 0 4px 20px;
}
.client-custom-item {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  padding: 12px 20px;
  border: 0;
  background: transparent;
  color: var(--color-text);
  font-size: 14px;
  text-align: left;
}
.client-custom-item:hover,
.client-custom-item.is-active,
.is-active > button {
  color: var(--color-brand);
  background: var(--color-nav-active);
}
.navigation-label {
  flex: 1;
}
.navigation-arrow,
.client-navigation-icon {
  flex-shrink: 0;
}
.navigation-tag {
  font-size: 10px;
  line-height: 16px;
  padding: 0 5px;
  border-radius: var(--radius-pill);
  background: var(--color-danger);
  color: var(--color-on-brand);
}
.is-collapsed > li > .client-custom-item {
  justify-content: center;
  padding: 14px 12px;
}
.is-collapsed > li > .client-custom-item .navigation-label,
.is-collapsed > li > .client-custom-item .navigation-tag,
.is-collapsed > li > .client-custom-item .navigation-arrow {
  display: none;
}
.is-collapsed > li > .navigation-children {
  display: none;
  position: absolute;
  left: 100%;
  top: 0;
  width: 220px;
  background: var(--color-surface);
  border-radius: var(--radius-control);
  box-shadow: var(--shadow-floating);
}
.is-collapsed > li:hover > .navigation-children,
.is-collapsed > li:focus-within > .navigation-children {
  display: block;
}
.is-collapsed > li > .navigation-children .custom-navigation {
  padding-left: 0;
}
</style>
