<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from "vue";
import { X } from "@lucide/vue";
import { registerDialog, useOverlay } from "@/composables/useOverlay";
const props = withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    pending?: boolean;
    closeWhilePending?: boolean;
    closeOnBackdrop?: boolean;
    closeOnEsc?: boolean;
    size?: "small" | "medium" | "large";
    initialFocus?: string;
    role?: "dialog" | "alertdialog";
    placement?: "center" | "drawer";
  }>(),
  {
    pending: false,
    closeWhilePending: false,
    closeOnBackdrop: true,
    closeOnEsc: true,
    size: "medium",
    role: "dialog",
    placement: "center",
  },
);
const emit = defineEmits<{ "update:open": [value: boolean]; close: [] }>();
const id = useId(),
  root = ref<HTMLElement>(),
  { layers } = useOverlay();
const index = computed(() =>
  layers.value.findIndex((layer) => layer.id === id),
);
const isTop = computed(() => index.value === layers.value.length - 1);
const canClose = computed(() => !props.pending || props.closeWhilePending);
let release: (() => void) | undefined,
  version = 0;
function close() {
  if (!isTop.value || !canClose.value) return;
  emit("update:open", false);
  emit("close");
}
watch(
  () => props.open,
  async (open) => {
    const current = ++version;
    release?.();
    release = undefined;
    if (!open) return;
    await nextTick();
    if (current !== version || !props.open || !root.value) return;
    release = registerDialog({
      id,
      element: root.value,
      close,
      canClose: () => canClose.value,
      canEscape: () => props.closeOnEsc,
      initialFocus: props.initialFocus,
    });
  },
  { immediate: true, flush: "post" },
);
onBeforeUnmount(() => {
  version++;
  release?.();
});
</script>
<template>
  <Teleport to="body"
    ><div
      v-if="open"
      ref="root"
      :class="[
        'theme-dialog-backdrop',
        { 'theme-dialog-backdrop--drawer': placement === 'drawer' },
      ]"
      data-ui-overlay-root
      :data-dialog-layer="id"
      :style="{ zIndex: `calc(var(--z-dialog) + ${Math.max(0, index) * 2})` }"
      @click.self="closeOnBackdrop && close()"
    >
      <section
        :class="[
          'theme-dialog',
          `theme-dialog--${size}`,
          { 'theme-dialog--drawer': placement === 'drawer' },
        ]"
        :role="role"
        aria-modal="true"
        :aria-labelledby="`${id}-title`"
        :aria-busy="pending"
        tabindex="-1"
      >
        <header class="theme-dialog-header">
          <h2 :id="`${id}-title`">{{ title }}</h2>
          <button
            type="button"
            class="theme-dialog-close ui-icon-button"
            :disabled="!canClose"
            aria-label="关闭对话框"
            @click="close"
          >
            <X :size="19" />
          </button>
        </header>
        <div class="theme-dialog-body"><slot /></div>
        <footer v-if="$slots.footer" class="theme-dialog-footer">
          <slot name="footer" />
        </footer>
      </section></div
  ></Teleport>
</template>
