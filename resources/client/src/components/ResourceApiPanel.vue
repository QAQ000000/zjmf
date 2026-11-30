<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { ref } from "vue";
import { RefreshCw, ServerCog } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import SecondVerificationField from "@/components/SecondVerificationField.vue";
import { date } from "@/utils/format";
const emit = defineEmits<{ reset: [] }>();
interface ResourceApi {
  available: boolean;
  eligible: boolean;
  requirements: { phone: boolean; realname: boolean };
  client: {
    api_open: number;
    api_create_time: number;
    lock_reason: string;
    api_count: number;
    ratio: string;
    agent_count: number;
    host_count: number;
    active_count: number;
  };
  dates: string[];
  form_api: number[];
  free_products: { id: number; name: string; ontrial: number; qty: number }[];
}
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<ResourceApi>(ref("/security/resource-api"));
const busy = ref(false);
const error = ref("");
const success = ref("");
const code = ref("");
const verificationType = ref("email");
async function action(reset = false) {
  const originalOpen=data.value?.client.api_open;
  if (busy.value || !data.value) return;
  if (
    !(await confirmAction({title:reset ? "重置资源 API 密钥" : "修改资源 API 状态",message:reset
        ? "重置密钥后，原有 API 客户端将无法继续使用旧密钥。确认重置？"
        : data.value.client.api_open
          ? "确认关闭资源 API？"
          : "确认开通资源 API？",detail:"主账号资源 API。修改后将影响已配置的调用方；请核对当前操作。",confirmLabel:reset ? "重置密钥" : "确认修改",tone:"warning"}))
  )
    return;
  if(busy.value||!data.value||originalOpen!==data.value.client.api_open)return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await request(
      reset ? "/security/resource-api/reset" : "/security/resource-api",
      {
        method: reset ? "POST" : "PUT",
        body: reset
          ? { code: code.value }
          : { api_open: data.value.client.api_open ? 0 : 1 },
      },
    );
    success.value = reset
      ? "API 密钥已重置，需重新查看并更新调用方配置"
      : "资源 API 设置已更新";
    if (reset) {
      code.value = "";
      emit("reset");
    }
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
    <div class="ui-between">
      <h2 class="ui-inline">
        <ServerCog :size="18" aria-hidden="true" />资源 API
      </h2>
      <button
        class="ui-icon-button"
        aria-label="刷新资源 API 概览"
        @click="reload"
      >
        <RefreshCw :size="17" aria-hidden="true" />
      </button>
    </div>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    /><PageState :loading="loading" :error="loadError" @retry="reload"
      ><template v-if="data"
        ><p v-if="!data.available" class="ui-notice ui-notice--info">
          当前站点暂未开放资源 API。
        </p>
        <template v-else
          ><p class="ui-description">
            当前状态：{{ data.client.api_open ? "已开通" : "未开通"
            }}<span v-if="data.client.api_create_time">
              · 开通时间 {{ date(data.client.api_create_time) }}</span
            >
          </p>
          <p v-if="data.requirements.phone" class="ui-notice ui-notice--info">
            请先在账号安全中绑定手机。
          </p>
          <p
            v-if="data.requirements.realname"
            class="ui-notice ui-notice--info"
          >
            请先完成实名认证。
          </p>
          <p v-if="data.client.lock_reason" class="ui-notice ui-notice--danger">
            {{ data.client.lock_reason }}
          </p>
          <div class="resource-api-stats ui-grid">
            <article>
              <p class="ui-muted">代理商品</p>
              <p class="ui-amount">{{ data.client.agent_count }}</p>
            </article>
            <article>
              <p class="ui-muted">API 产品</p>
              <p class="ui-amount">
                {{ data.client.active_count }} / {{ data.client.host_count }}
              </p>
            </article>
            <article>
              <p class="ui-muted">昨日请求</p>
              <p class="ui-amount">{{ data.client.api_count }}</p>
            </article>
          </div>
          <div class="ui-actions">
            <button
              class="ui-button"
              :disabled="busy || (!data.eligible && !data.client.api_open)"
              @click="action()"
            >
              {{ data.client.api_open ? "关闭资源 API" : "开通资源 API" }}
            </button>
          </div>
          <h3 class="resource-api-heading">最近 7 日请求</h3>
          <div class="ui-table-wrap">
            <table class="ui-table">
              <thead>
                <tr>
                  <th v-for="day in data.dates" :key="day">{{ day }}</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td v-for="(count, index) in data.form_api" :key="index">
                    {{ count }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <template v-if="data.free_products.length"
            ><h3 class="resource-api-heading">API 商品配额</h3>
            <div class="ui-table-wrap">
              <table class="ui-table">
                <thead>
                  <tr>
                    <th>商品</th>
                    <th>试用配额</th>
                    <th>购买配额</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="product in data.free_products" :key="product.id">
                    <td>{{ product.name }}</td>
                    <td>{{ product.ontrial }}</td>
                    <td>{{ product.qty }}</td>
                  </tr>
                </tbody>
              </table>
            </div></template
          >
          <form
            class="ui-form resource-api-reset"
            @submit.prevent="action(true)"
          >
            <h3>重置资源 API 密钥</h3>
            <SecondVerificationField
              v-model="code"
              v-model:type="verificationType"
              action="modify_api_pwd"
            />
            <div class="ui-actions">
              <button
                class="ui-button ui-button-danger"
                type="submit"
                :disabled="busy"
              >
                重置密钥
              </button>
            </div>
          </form></template
        ></template
      ></PageState
    >
  </section>
</template>
<style scoped>
.resource-api-stats {
  padding: var(--space-5) 0;
}
.resource-api-heading {
  margin: var(--space-6) 0 var(--space-3);
}
.resource-api-reset {
  margin-top: var(--space-6);
  max-width: 660px;
}
</style>
