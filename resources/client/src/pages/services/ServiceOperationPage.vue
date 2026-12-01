<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { ArrowLeft, Download, KeyRound, RotateCcw } from "@lucide/vue";
import { request, ApiError, errorMessage, downloadFile } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { date } from "@/utils/format";
import ActionFeedback from "@/components/ActionFeedback.vue";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import VerificationDialog from "@/components/VerificationDialog.vue";
import { reinstallBody } from "@/modules/services/lifecycle";
interface Log {
  id: number;
  create_time: number;
  description: string;
  ipaddr: string;
}
interface DownloadRow {
  id: number;
  name: string;
  create_time: number;
  amount: number;
}
interface Os {
  os_id: number;
  name: string;
  group_name: string;
}
const props = withDefaults(
  defineProps<{ embedded?: boolean; operation?: string }>(),
  { embedded: false },
);
const emit = defineEmits<{ submitted: [kind: string, hostId: string] }>();
const route = useRoute(),
  auth = useAuthStore(),
  id = computed(() => String(route.params.id)),
  operation = computed(() => String(props.operation ?? route.params.operation));
const title = computed(
  () =>
    ({
      reinstall: "重装系统",
      password: "重置密码",
      logs: "操作日志",
      downloads: "相关下载",
    })[operation.value] ?? "服务管理",
);
const loading = ref(false),
  busy = ref(false),
  error = ref(""),
  success = ref(""),
  verify = ref(false),
  page = ref(1),
  total = ref(0);
const logs = ref<Log[]>([]),
  downloads = ref<DownloadRow[]>([]),
  systems = ref<Os[]>([]),
  osId = ref(0);
const password = ref(""),
  confirmation = ref(""),
  port = ref(22),
  formatData = ref(false),
  acknowledge = ref(false);
const dedicated = ref(false),
  partType = ref(0),
  disk = ref(0),
  partitionAction = ref(0),
  partitionPreset = ref(""),
  checkDiskSize = ref(true);
const permitted = computed(
  () =>
    !["reinstall", "password"].includes(operation.value) ||
    auth.can("manageproducts"),
);
let loadVersion = 0;
let loadController: AbortController | undefined;
async function load() {
  const version = ++loadVersion;
  loadController?.abort();
  loadController = new AbortController();
  const signal = loadController.signal;
  const hostId = id.value,
    kind = operation.value;
  loading.value = true;
  error.value = "";
  success.value = "";
  logs.value = [];
  downloads.value = [];
  systems.value = [];
  osId.value = 0;
  dedicated.value = false;
  try {
    if (kind === "logs") {
      const r = await request<{ list: Log[]; count: number }>(
        `/hosts/${hostId}/logs`,
        { query: { page: page.value, limit: 20 }, signal },
      );
      if (version !== loadVersion) return;
      logs.value = r.data.list;
      total.value = Number(r.data.count);
    } else if (kind === "downloads") {
      const result = await request<{ download: DownloadRow[] }>(
        `/hosts/${hostId}/downloads`,
        { signal },
      );
      if (version !== loadVersion) return;
      downloads.value = result.data.download;
    } else if (kind === "reinstall" && permitted.value) {
      const result = await request<{ os: Os[]; dedicated: boolean }>(
        `/hosts/${hostId}/reinstall/options`,
        { signal },
      );
      if (version !== loadVersion) return;
      systems.value = result.data.os;
      dedicated.value = result.data.dedicated;
      osId.value = systems.value[0]?.os_id ?? 0;
    }
  } catch (failure) {
    if (version === loadVersion && !signal.aborted)
      error.value = errorMessage(failure);
  } finally {
    if (version === loadVersion) loading.value = false;
  }
}
async function submit() {
  const version = loadVersion,
    hostId = id.value,
    kind = operation.value;
  if (busy.value || loading.value || !permitted.value) return;
  if (password.value !== confirmation.value) {
    error.value = "两次输入的密码不一致";
    return;
  }
  if (operation.value === "reinstall" && (!acknowledge.value || !osId.value))
    return;
  if (
    !(await confirmAction({
      title: title.value,
      message:
        operation.value === "reinstall"
          ? "重装系统会清除系统盘数据，确认已备份并继续？"
          : "确认重置此服务的登录密码？",
      detail: `服务 #${id.value}。${operation.value === "reinstall" ? `系统：${systems.value.find((item) => item.os_id === osId.value)?.name ?? osId.value}；安装磁盘：disk${disk.value}。` : "原登录密码将在模块执行成功后失效。"}`,
      confirmLabel: `确认${title.value}`,
      tone: operation.value === "reinstall" ? "danger" : "warning",
    }))
  )
    return;
  if (
    version !== loadVersion ||
    hostId !== id.value ||
    kind !== operation.value ||
    busy.value ||
    loading.value ||
    !permitted.value
  )
    return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    const body =
      kind === "password"
        ? { password: password.value, other_user: 0, user: "", action: "" }
        : reinstallBody({
            osId: osId.value,
            password: password.value,
            port: port.value,
            formatData: formatData.value,
            partType: partType.value,
            disk: disk.value,
            action: partitionAction.value,
            mcon: partitionPreset.value,
            checkDiskSize: checkDiskSize.value,
          });
    const r = await request(
      `/hosts/${hostId}/module/${kind === "password" ? "repassword" : "reinstall"}`,
      { method: "PUT", body },
    );
    if (version !== loadVersion) return;
    success.value =
      typeof r.msg === "string" ? r.msg : "操作已提交，请查看服务状态";
    password.value = "";
    confirmation.value = "";
    acknowledge.value = false;
    emit("submitted", kind, hostId);
  } catch (failure) {
    if (version !== loadVersion) return;
    error.value = errorMessage(failure);
    if (failure instanceof ApiError) {
      const d = failure.payload.data;
      if (
        failure.payload.second_verify ||
        (d && typeof d === "object" && "second_verify" in d)
      )
        verify.value = true;
    }
  } finally {
    if (version === loadVersion) busy.value = false;
  }
}
async function download(row: DownloadRow) {
  if (busy.value || loading.value) return;
  const version = loadVersion;
  busy.value = true;
  error.value = "";
  try {
    await downloadFile(
      `/hosts/${encodeURIComponent(id.value)}/downloads/${row.id}`,
      row.name,
    );
  } catch (failure) {
    if (version === loadVersion) error.value = errorMessage(failure);
  } finally {
    if (version === loadVersion) busy.value = false;
  }
}
watch(
  [id, operation],
  () => {
    page.value = 1;
    busy.value = false;
    password.value = confirmation.value = "";
    acknowledge.value = formatData.value = verify.value = false;
    port.value = 22;
    partType.value = disk.value = partitionAction.value = 0;
    partitionPreset.value = "";
    checkDiskSize.value = true;
  },
  { flush: "sync" },
);
watch([id, operation, page], load, { immediate: true });
onBeforeUnmount(() => {
  loadVersion++;
  loadController?.abort();
});
</script>
<template>
  <header v-if="!embedded" class="ui-page-heading">
    <div>
      <RouterLink class="ui-muted" :to="`/services/${id}`"
        ><ArrowLeft :size="14" /> 服务详情</RouterLink
      >
      <h1 class="ui-page-title">{{ title }}</h1>
    </div>
  </header>
  <ActionFeedback :error="error" :success="success" />
  <PageState :loading="loading" :error="''" @retry="load"
    ><section v-if="!permitted" class="ui-card">
      <h2>没有产品管理权限</h2>
      <p>此子账户不能执行重装系统或重置密码操作。</p>
    </section>
    <section v-else-if="operation === 'logs'" class="ui-card">
      <div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>时间</th>
              <th>操作内容</th>
              <th>IP 地址</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="log in logs" :key="log.id">
              <td>{{ date(log.create_time) }}</td>
              <td class="service-log-content">{{ log.description }}</td>
              <td>{{ log.ipaddr }}</td>
            </tr>
            <tr v-if="!logs.length">
              <td colspan="3" class="ui-empty">暂无操作日志</td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination v-model:page="page" :total="total" :limit="20" />
    </section>
    <section v-else-if="operation === 'downloads'" class="ui-card">
      <div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>文件名称</th>
              <th>更新时间</th>
              <th>下载次数</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="file in downloads" :key="file.id">
              <td>{{ file.name }}</td>
              <td>{{ date(file.create_time) }}</td>
              <td>{{ file.amount }}</td>
              <td>
                <button
                  class="ui-button"
                  :disabled="busy"
                  @click="download(file)"
                >
                  <Download :size="15" />下载
                </button>
              </td>
            </tr>
            <tr v-if="!downloads.length">
              <td colspan="4" class="ui-empty">暂无相关下载</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <form
      v-else
      class="ui-card service-operation-form"
      @submit.prevent="submit"
    >
      <h2>
        <RotateCcw v-if="operation === 'reinstall'" :size="20" /><KeyRound
          v-else
          :size="20"
        />{{ title }}
      </h2>
      <p v-if="operation === 'reinstall'" class="ui-warning">
        重装会清除系统盘数据，请先完成备份。勾选格式化数据盘将同时删除数据盘内容。
      </p>
      <template v-if="operation === 'reinstall'"
        ><label class="ui-field"
          >操作系统<select
            v-model.number="osId"
            class="ui-input"
            :disabled="busy"
            required
          >
            <option
              v-for="system in systems"
              :key="system.os_id"
              :value="system.os_id"
            >
              {{ system.group_name }} {{ system.name }}
            </option>
          </select></label
        >
        <p v-if="!systems.length" class="ui-error">
          当前服务未提供可用的系统镜像，请联系支持。
        </p>
        <label class="ui-field"
          >远程连接端口<input
            v-model.number="port"
            class="ui-input"
            type="number"
            min="1"
            max="65535"
            required
            :disabled="busy" /></label></template
      ><label class="ui-field"
        >{{ operation === "reinstall" ? "新系统密码" : "新密码"
        }}<input
          v-model="password"
          class="ui-input"
          type="password"
          autocomplete="new-password"
          required
          minlength="6"
          maxlength="200"
          :disabled="busy" /></label
      ><label class="ui-field"
        >再次确认密码<input
          v-model="confirmation"
          class="ui-input"
          type="password"
          autocomplete="new-password"
          required
          :disabled="busy" /></label
      ><template v-if="operation === 'reinstall'">
        <fieldset v-if="dedicated" class="ui-card">
          <legend>专用服务器分区设置</legend>
          <label class="ui-field"
            >格式化范围<select
              v-model.number="partType"
              class="ui-input"
              :disabled="busy"
            >
              <option :value="0">全盘格式化</option>
              <option :value="1">仅格式化第一分区</option>
            </select></label
          >
          <p class="ui-warning">
            全盘格式化会清除目标磁盘全部分区。跨 Linux / Windows
            切换时仅重装第一分区可能失败。
          </p>
          <label class="ui-field"
            >安装磁盘编号<input
              v-model.number="disk"
              class="ui-input"
              type="number"
              min="0"
              step="1"
              required
              :disabled="busy"
            /><small class="ui-muted"
              >0 表示 disk0，请以设备实际磁盘信息为准。</small
            ></label
          ><label class="ui-field"
            >分区配置<select
              v-model.number="partitionAction"
              class="ui-input"
              :disabled="busy"
            >
              <option :value="0">默认分区配置</option>
              <option :value="1">指定附加分区配置</option>
            </select></label
          ><label v-if="partitionAction === 1" class="ui-field"
            >附加分区配置编号<input
              v-model="partitionPreset"
              class="ui-input"
              type="number"
              min="0"
              step="1"
              required
              :disabled="busy"
            /><small class="ui-muted"
              >使用设备提供的有效配置编号。</small
            ></label
          ><label class="ui-check"
            ><input
              v-model="checkDiskSize"
              type="checkbox"
              :disabled="busy"
            />检查磁盘分区大小</label
          >
        </fieldset>
        <RouterLink class="ui-button" :to="`/services/${id}/reinstall-status`"
          >查看重装进度 / 中止任务</RouterLink
        ><RouterLink class="ui-button" :to="`/services/${id}/addons`"
          >查看重装次数 / 购买次数</RouterLink
        >
        <label class="ui-check"
          ><input
            v-model="formatData"
            type="checkbox"
            :disabled="busy"
          />同时格式化数据盘</label
        ><label class="ui-check"
          ><input
            v-model="acknowledge"
            type="checkbox"
            required
            :disabled="busy"
          />已备份数据，确认重装可能造成数据丢失</label
        ></template
      ><button
        class="ui-button ui-button--primary"
        :disabled="
          busy || (operation === 'reinstall' && (!osId || !acknowledge))
        "
      >
        {{ busy ? "正在提交…" : `确认${title}` }}
      </button>
    </form> </PageState
  ><VerificationDialog
    v-if="verify"
    @close="verify = false"
    @verified="
      verify = false;
      success = '安全验证完成，请重新确认并提交操作';
    "
  />
</template>
<style scoped>
.service-operation-form {
  max-width: 46rem;
}
.service-operation-form h2 {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  margin-top: 0;
}
.service-operation-form .ui-field,
.service-operation-form .ui-check {
  margin-bottom: var(--space-5);
}
.service-log-content {
  white-space: pre-line;
  overflow-wrap: anywhere;
  min-width: 12rem;
}
</style>
