import { onScopeDispose, ref, watch } from "vue";
import type { Ref } from "vue";
import { errorMessage, request } from "@/api/http";

/** Cancel old pages and refuse stale responses after filters or route parameters change. */
export function useResource<T>(
  path: Ref<string>,
  query: Ref<Record<string, unknown>> = ref({}),
) {
  const data = ref<T | null>(null) as Ref<T | null>;
  const loading = ref(false);
  const error = ref("");
  let controller: AbortController | null = null;
  let version = 0;
  async function reload() {
    controller?.abort();
    controller = new AbortController();
    const current = ++version;
    loading.value = true;
    error.value = "";
    data.value = null;
    try {
      const result = await request<T>(path.value, {
        query: query.value,
        signal: controller.signal,
      });
      if (current === version) data.value = result.data;
    } catch (err) {
      if (
        current === version &&
        !(err instanceof DOMException && err.name === "AbortError")
      )
        error.value = errorMessage(err);
    } finally {
      if (current === version) loading.value = false;
    }
  }
  watch([path, query], reload, { immediate: true, deep: true });
  onScopeDispose(() => {
    version++;
    controller?.abort();
  });
  return { data, loading, error, reload };
}
