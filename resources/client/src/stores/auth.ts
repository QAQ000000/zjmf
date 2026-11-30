import { computed, ref } from "vue";
import { defineStore } from "pinia";
import { request, setBearer, storedToken } from "@/api/http";
import type { ApiResponse } from "@/api/http";
import type { BootstrapData } from "@/api/types";

export const useAuthStore = defineStore("auth", () => {
  const token = ref(storedToken());
  setBearer(token.value);
  const bootstrap = ref<BootstrapData | null>(null);
  const pending = ref(false);
  const user = computed(() => bootstrap.value?.user ?? null);
  const permissions = computed(() => bootstrap.value?.auth.permissions ?? []);
  const isAuthenticated = computed(() =>
    Boolean(token.value && bootstrap.value?.auth.authenticated),
  );
  let inflight: Promise<void> | null = null;
  let epoch = 0;
  function clear() {
    epoch++;
    token.value = "";
    setBearer("");
    bootstrap.value = null;
    inflight = null;
    pending.value = false;
    window.dispatchEvent(new Event("client:identity-changed"));
  }
  window.addEventListener("client:unauthenticated", clear);
  function can(permission: string) {
    return (
      isAuthenticated.value &&
      (bootstrap.value?.auth.contact_id === 0 ||
        permissions.value.includes(permission))
    );
  }
  async function initialize(force = false): Promise<void> {
    if (!force && bootstrap.value) return;
    if (inflight) return inflight;
    const version = epoch;
    pending.value = true;
    inflight = request<BootstrapData>("/bootstrap")
      .then((result) => {
        if (version !== epoch) return;
        bootstrap.value = result.data;
        if (!result.data.auth.authenticated && token.value) {
          token.value = "";
          setBearer("");
        }
      })
      .finally(() => {
        if (version === epoch) {
          pending.value = false;
          inflight = null;
        }
      });
    return inflight;
  }
  async function accept<T>(result: ApiResponse<T>) {
    if (typeof result.jwt === "string" && result.jwt) {
      if (result.jwt !== token.value)
        window.dispatchEvent(new Event("client:identity-changed"));
      epoch++;
      bootstrap.value = null;
      inflight = null;
      token.value = result.jwt;
      setBearer(result.jwt);
      await initialize(true);
    }
    return result;
  }
  async function login(payload: Record<string, unknown>) {
    return accept(await request("/login", { method: "POST", body: payload }));
  }
  async function register(payload: Record<string, unknown>) {
    return accept(
      await request("/register", { method: "POST", body: payload }),
    );
  }
  async function logout() {
    try {
      if (token.value) await request("/logout", { method: "POST" });
    } finally {
      clear();
      window.dispatchEvent(new Event("client:logout"));
      await initialize(true);
    }
  }
  return {
    token,
    bootstrap,
    pending,
    user,
    permissions,
    isAuthenticated,
    can,
    initialize,
    login,
    register,
    acceptExternal: accept,
    logout,
    clear,
  };
});
