<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { ref } from "vue";
import { Link2, Unlink } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { errorMessage, request } from "@/api/http";
import { pendingOauthLink, setPendingOauthLink } from "@/utils/oauth";
import { safeUrl } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
interface Binding {
  name: string;
  dirName: string;
  oauth: "bind" | "unbind";
  username?: string;
  available?: boolean;
}
const auth = useAuthStore();
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<Binding[]>(ref("/oauth-bindings"));
const busy = ref(false);
const error = ref("");
const success = ref("");
async function action(provider: Binding, unbind = false) {
  if (busy.value) return;
  if (unbind && !(await confirmAction({title:"解除第三方账号绑定",message:`确认解除 ${provider.name} 绑定？`,detail:`登录方式：${provider.name}。解除后该第三方账号将不能用于登录此主账号。`,confirmLabel:"解除绑定",tone:"danger"}))) return;
  if(busy.value)return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    const result = await request<{ url?: string }>(
      `/oauth-bindings/${encodeURIComponent(provider.dirName)}/${unbind ? "unbind" : "authorize"}`,
      { method: "POST" },
    );
    if (unbind) {
      success.value = "已解除绑定";
      await reload();
    } else {
      const target = safeUrl(result.data?.url);
      if (!target) throw new Error("未返回有效授权地址");
      window.location.assign(target);
    }
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function confirmPending() {
  if (busy.value || !pendingOauthLink.value) return;
  busy.value = true;
  error.value = "";
  try {
    await request("/oauth/link", {
      method: "POST",
      body: { ticket: pendingOauthLink.value.ticket },
    });
    setPendingOauthLink(null);
    success.value = "第三方账号已关联";
    await reload();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <section class="ui-card">
    <h2 class="ui-section-heading">
      <Link2 :size="18" aria-hidden="true" />第三方账号绑定
    </h2>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    />
    <div v-if="pendingOauthLink" class="ui-notice ui-notice--info">
      <p>
        即将将 {{ pendingOauthLink.provider }} 关联到当前账号：{{
          auth.user?.username
        }}。请确认这是您要关联的账号。
      </p>
      <div class="ui-actions">
        <button
          class="ui-button ui-button-primary"
          :disabled="busy"
          @click="confirmPending"
        >
          确认关联</button
        ><button
          class="ui-button"
          :disabled="busy"
          @click="setPendingOauthLink(null)"
        >
          取消
        </button>
      </div>
    </div>
    <PageState
      :loading="loading"
      :error="loadError"
      :empty="!data?.length"
      empty-text="当前没有可用的第三方登录方式"
      @retry="reload"
      ><div class="ui-stack">
        <div
          v-for="provider in data"
          :key="provider.dirName"
          class="ui-between"
        >
          <div>
            <h3>{{ provider.name }}</h3>
            <p class="ui-description">
              {{
                provider.oauth === "bind"
                  ? `已绑定 ${provider.username || ""}`
                  : "尚未绑定"
              }}
            </p>
          </div>
          <button
            class="ui-button"
            :disabled="busy || provider.available === false"
            @click="action(provider, provider.oauth === 'bind')"
          >
            <Unlink
              v-if="provider.oauth === 'bind'"
              :size="16"
              aria-hidden="true"
            /><Link2 v-else :size="16" aria-hidden="true" />{{
              provider.oauth === "bind" ? "解除绑定" : "绑定账号"
            }}
          </button>
        </div>
      </div></PageState
    >
  </section>
</template>
