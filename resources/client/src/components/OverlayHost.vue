<script setup lang="ts">
import { inject, onBeforeUnmount } from "vue";
import { routerKey } from "vue-router";
import { AlertTriangle, CheckCircle2, Info, X } from "@lucide/vue";
import UiDialog from "./UiDialog.vue";
import {
  dismissToast,
  disposeOverlays,
  settleConfirmation,
  useOverlay,
} from "@/composables/useOverlay";
const { confirmation, notifications } = useOverlay();
const router = inject(routerKey, undefined);
const removeGuard = router?.afterEach(() => settleConfirmation(false));
onBeforeUnmount(() => {
  removeGuard?.();
  disposeOverlays();
});
</script>
<template>
  <UiDialog
    :open="Boolean(confirmation)"
    :title="confirmation?.title ?? '操作确认'"
    role="alertdialog"
    size="small"
    initial-focus="[data-dialog-cancel]"
    @update:open="!$event && settleConfirmation(false)"
  >
    <div
      :class="[
        'theme-confirm-message',
        `theme-confirm-message--${confirmation?.tone ?? 'primary'}`,
      ]"
    >
      <AlertTriangle
        v-if="confirmation?.tone !== 'primary'"
        :size="23"
        aria-hidden="true"
      /><Info v-else :size="23" aria-hidden="true" />
      <p>{{ confirmation?.message }}</p>
    </div>
    <p v-if="confirmation?.detail" class="theme-confirm-detail">
      {{ confirmation.detail }}
    </p>
    <template #footer
      ><button
        data-dialog-cancel
        type="button"
        class="ui-button"
        @click="settleConfirmation(false)"
      >
        {{ confirmation?.cancelLabel ?? "取消" }}</button
      ><button
        type="button"
        :class="[
          'ui-button',
          confirmation?.tone === 'danger'
            ? 'ui-button--danger'
            : 'ui-button--primary',
        ]"
        @click="settleConfirmation(true)"
      >
        {{ confirmation?.confirmLabel ?? "确定" }}
      </button></template
    >
  </UiDialog>
  <Teleport to="body"
    ><div class="theme-toast-stack" data-ui-toast-root aria-label="操作通知">
      <div
        v-for="item in notifications"
        :key="item.id"
        :class="['theme-toast', `theme-toast--${item.tone}`]"
        :role="item.tone === 'error' ? 'alert' : 'status'"
      >
        <CheckCircle2
          v-if="item.tone === 'success'"
          :size="21"
          aria-hidden="true"
        /><AlertTriangle
          v-else-if="item.tone === 'error'"
          :size="21"
          aria-hidden="true"
        /><Info v-else :size="21" aria-hidden="true" /><span>{{
          item.message
        }}</span
        ><button
          type="button"
          class="ui-icon-button"
          aria-label="关闭通知"
          @click="dismissToast(item.id)"
        >
          <X :size="16" />
        </button>
      </div></div
  ></Teleport>
</template>
