<script setup lang="ts">
withDefaults(defineProps<{ title: string; description?: string }>(), {
  description: "",
});
</script>
<template>
  <header class="legacy-page-header" data-legacy-region="page-header">
    <div class="legacy-page-heading">
      <h1>{{ title }}</h1>
      <nav aria-label="面包屑">
        <RouterLink to="/dashboard">用户中心</RouterLink
        ><span aria-hidden="true">/</span><span>{{ title }}</span>
      </nav>
    </div>
    <p v-if="description" class="legacy-page-description">{{ description }}</p>
    <div v-if="$slots.actions" class="legacy-page-actions">
      <slot name="actions" />
    </div>
  </header>
</template>
<style scoped>
.legacy-page-header {
  margin-bottom: 24px;
  min-width: 0;
}
.legacy-page-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  min-height: 21px;
}
.legacy-page-heading h1 {
  font-size: 16px;
  line-height: 1.3;
  font-weight: 700;
  color: var(--color-text-strong);
}
.legacy-page-heading nav {
  display: flex;
  gap: 10px;
  align-items: center;
  font-size: 13px;
  color: var(--color-text-secondary);
  min-width: 0;
}
.legacy-page-heading nav a {
  color: var(--color-text);
}
.legacy-page-description {
  margin-top: 8px;
  color: var(--color-text-secondary);
}
.legacy-page-actions {
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 16px;
}
@media (max-width: 575px) {
  .legacy-page-heading {
    align-items: flex-start;
  }
  .legacy-page-heading nav {
    font-size: 12px;
    gap: 6px;
    flex-wrap: wrap;
    justify-content: flex-end;
  }
  .legacy-page-heading h1 {
    flex-shrink: 0;
  }
}
</style>
