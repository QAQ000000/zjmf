import { onScopeDispose, ref, watch } from "vue";
import type { Ref } from "vue";
import { errorMessage, request } from "@/api/http";
import { processingPowerStates } from "@/modules/services/presentation";
import type {
  ServiceDetail,
  ServicePanel,
} from "@/modules/services/presentation";

/** Detail, driver discovery and live status have independent lifetimes and loading states. */
export function useServiceDetail(id: Ref<string>) {
  const data = ref<ServiceDetail | null>(null);
  const loading = ref(false),
    error = ref("");
  const panel = ref<ServicePanel | null>(null),
    panelLoading = ref(false),
    panelError = ref("");
  const power = ref(""),
    powerDescription = ref(""),
    powerLoading = ref(false),
    powerError = ref("");
  let detailController: AbortController | undefined,
    panelController: AbortController | undefined,
    powerController: AbortController | undefined;
  let detailVersion = 0,
    panelVersion = 0,
    powerVersion = 0;
  let pollTimer: ReturnType<typeof setTimeout> | undefined;
  let pollingUntil = 0;

  function stopPolling() {
    clearTimeout(pollTimer);
    pollTimer = undefined;
    pollingUntil = 0;
  }

  async function powerStatus() {
    if (!panel.value?.power || panelLoading.value) return;
    powerController?.abort();
    const controller = (powerController = new AbortController());
    const version = ++powerVersion,
      hostId = id.value;
    powerLoading.value = true;
    powerError.value = "";
    try {
      const result = await request<{
        power?: string;
        status?: string;
        des?: string;
        msg?: string;
      }>(`/hosts/${hostId}/module/status`, {
        query: { type: "host" },
        signal: controller.signal,
      });
      if (version !== powerVersion || hostId !== id.value) return;
      power.value = result.data.status ?? result.data.power ?? "unknown";
      powerDescription.value = result.data.des ?? result.data.msg ?? "";
      if (processingPowerStates.has(power.value) && Date.now() < pollingUntil) {
        clearTimeout(pollTimer);
        pollTimer = setTimeout(() => void powerStatus(), 3000);
      } else stopPolling();
    } catch (failure) {
      if (version === powerVersion && !controller.signal.aborted) {
        powerError.value = errorMessage(failure);
        stopPolling();
      }
    } finally {
      if (version === powerVersion) powerLoading.value = false;
    }
  }

  async function refreshPowerAfterAction() {
    stopPolling();
    pollingUntil = Date.now() + 120000;
    await powerStatus();
  }

  async function loadPanel() {
    if (!data.value?.presentation.module_candidate) return;
    panelController?.abort();
    powerController?.abort();
    ++powerVersion;
    powerLoading.value = false;
    stopPolling();
    const controller = (panelController = new AbortController());
    const version = ++panelVersion,
      hostId = id.value;
    panelLoading.value = true;
    panelError.value = "";
    try {
      const result = await request<ServicePanel>(`/hosts/${hostId}/panel`, {
        signal: controller.signal,
      });
      if (version !== panelVersion || hostId !== id.value) return;
      panel.value = result.data;
      if (!result.data.power) {
        power.value = powerDescription.value = powerError.value = "";
      }
    } catch (failure) {
      if (version === panelVersion && !controller.signal.aborted)
        panelError.value = errorMessage(failure);
    } finally {
      if (version === panelVersion) panelLoading.value = false;
    }
  }

  async function reload() {
    detailController?.abort();
    panelController?.abort();
    powerController?.abort();
    ++panelVersion;
    ++powerVersion;
    stopPolling();
    const controller = (detailController = new AbortController());
    const version = ++detailVersion,
      hostId = id.value;
    loading.value = true;
    error.value = "";
    data.value = null;
    panel.value = null;
    panelLoading.value = false;
    panelError.value =
      power.value =
      powerDescription.value =
      powerError.value =
        "";
    powerLoading.value = false;
    try {
      const result = await request<ServiceDetail>(
        `/hosts/${hostId}/presentation`,
        { signal: controller.signal },
      );
      if (version !== detailVersion || hostId !== id.value) return;
      data.value = result.data;
      // Driver discovery may involve the supplier: never delay the local product summary for it.
      if (result.data.presentation.module_candidate) void loadPanel();
    } catch (failure) {
      if (version === detailVersion && !controller.signal.aborted)
        error.value = errorMessage(failure);
    } finally {
      if (version === detailVersion) loading.value = false;
    }
  }

  watch(id, reload, { immediate: true });
  onScopeDispose(() => {
    ++detailVersion;
    ++panelVersion;
    ++powerVersion;
    detailController?.abort();
    panelController?.abort();
    powerController?.abort();
    stopPolling();
  });
  return {
    data,
    loading,
    error,
    reload,
    panel,
    panelLoading,
    panelError,
    loadPanel,
    power,
    powerDescription,
    powerLoading,
    powerError,
    powerStatus,
    refreshPowerAfterAction,
  };
}
