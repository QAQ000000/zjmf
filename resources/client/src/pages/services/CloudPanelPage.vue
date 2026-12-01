<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, reactive, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { ArrowLeft, RefreshCw } from "@lucide/vue";
import { request, ApiError, errorMessage } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { date } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
import VerificationDialog from "@/components/VerificationDialog.vue";
const names = {
  snapshot: "快照 / 备份",
  security_groups: "安全组",
  setting: "启动与 ISO",
  nat_acl: "NAT 转发",
  nat_web: "共享建站",
} as const;
type Section = keyof typeof names;
type Row = Record<string, string | number | null>;
interface Panel {
  sections: string[];
  actions: string[];
  list?: Row[];
  disk?: Row[];
  support_snap?: boolean;
  support_backup?: boolean;
  host_type?: string;
  snap_num?: number;
  backup_num?: number;
  used?: unknown;
  protocols?: { name: string; value: string; port: string }[];
  iso?: string | number;
  iso_name?: string;
  bootorder?: string;
  iso2?: { id: number | string; name: string }[];
  nat_host_ip?: string;
}
const props = withDefaults(
  defineProps<{
    embedded?: boolean;
    section?: string;
    capabilities?: { type?: string; function: string }[];
  }>(),
  { embedded: false },
);
const route = useRoute(),
  auth = useAuthStore(),
  id = computed(() => String(route.params.id)),
  selected = ref<Section>("snapshot"),
  sections = ref<Section[]>([]),
  data = ref<Panel | null>(null),
  loading = ref(false),
  busy = ref(false),
  error = ref(""),
  success = ref(""),
  verify = ref(false);
const snapshot = reactive({ id: "", name: "", kind: "snap" }),
  group = reactive({ name: "", description: "" }),
  natAcl = reactive({ name: "", ext_port: 0, int_port: 22, protocol: 1 }),
  natWeb = reactive({ domain: "", ext_port: 80, int_port: 80 }),
  iso = ref(""),
  boot = ref("");
const groupId = ref(""),
  rules = ref<Row[] | null>(null),
  ruleLoading = ref(false);
const rule = reactive({
  port: "",
  ip: "0.0.0.0/0",
  protocol: "tcp",
  direction: "",
  description: "",
  start_port: 0,
  end_port: 0,
  start_ip: "",
  end_ip: "",
  priority: 100,
  action: "",
});
let controller: AbortController | undefined,
  epoch = 0,
  ruleEpoch = 0,
  mutationEpoch = 0;
const rows = computed(() => data.value?.list ?? []),
  can = (action: string) =>
    auth.can("manageproducts") && Boolean(data.value?.actions.includes(action));
const currentGroup = computed(() =>
  rows.value.find((row) => String(row.id) === groupId.value),
);
function protocolLabel(value: unknown) {
  return (
    ({ 1: "TCP", 2: "UDP", 3: "TCP / UDP" } as Record<string, string>)[
      String(value)
    ] ?? text(value)
  );
}
function known(value: string): value is Section {
  return Object.prototype.hasOwnProperty.call(names, value);
}
function reset() {
  snapshot.id = "";
  snapshot.name = "";
  groupId.value = "";
  rules.value = null;
  ruleLoading.value = false;
  ruleEpoch++;
  group.name = "";
  group.description = "";
}
function text(value: unknown) {
  return typeof value === "string" || typeof value === "number"
    ? String(value)
    : value === null || value === undefined
      ? "—"
      : JSON.stringify(value);
}
async function load(section?: Section) {
  controller?.abort();
  controller = new AbortController();
  const current = ++epoch,
    hostId = id.value,
    signal = controller.signal;
  loading.value = true;
  error.value = "";
  data.value = null;
  reset();
  try {
    let choice = section;
    if (!choice) {
      const capabilities =
        props.capabilities ??
        (
          await request<{ type: string; function: string }[]>(
            `/hosts/${hostId}/module`,
            { signal },
          )
        ).data;
      if (current !== epoch) return;
      sections.value = [
        ...new Set(
          capabilities
            .filter((item) => item.type === "custom" && known(item.function))
            .map((item) => item.function as Section),
        ),
      ];
      const query = String(props.section ?? route.query.section ?? "");
      choice =
        known(query) && sections.value.includes(query)
          ? query
          : sections.value[0];
    }
    if (!choice) {
      sections.value = [];
      return;
    }
    selected.value = choice;
    const result = await request<Panel>(`/hosts/${hostId}/cloud/${choice}`, {
      signal,
    });
    if (current !== epoch) return;
    data.value = result.data;
    sections.value = result.data.sections.filter(known);
    iso.value = String(result.data.iso ?? "");
    boot.value = result.data.bootorder ?? "";
    snapshot.id = String(result.data.disk?.[0]?.id ?? "");
    snapshot.kind =
      result.data.support_snap && result.data.actions.includes("createSnap")
        ? "snap"
        : "backup";
    rule.protocol = result.data.protocols?.[0]?.value ?? "tcp";
  } catch (failure) {
    if (current === epoch && !signal.aborted)
      error.value = errorMessage(failure);
  } finally {
    if (current === epoch) loading.value = false;
  }
}
async function act(
  action: string,
  body: Record<string, unknown>,
  question: string,
) {
  const hostId = id.value,
    current = epoch,
    mutation = mutationEpoch;
  if (
    busy.value ||
    loading.value ||
    !can(action) ||
    !(await confirmAction({
      title: "云服务操作确认",
      message: question,
      detail: `服务 #${id.value}。${action.startsWith("restore") ? "恢复可能覆盖现有磁盘数据，请先完成备份。" : action.startsWith("del") ? "删除将移除所选资源，请确认目标资源无误。" : "确认后将把此配置应用到当前服务。"}`,
      confirmLabel: "确认操作",
      tone:
        action.startsWith("del") || action.startsWith("restore")
          ? "danger"
          : "warning",
    }))
  )
    return false;
  if (
    current !== epoch ||
    hostId !== id.value ||
    busy.value ||
    loading.value ||
    !can(action)
  )
    return false;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    const result = await request(`/hosts/${hostId}/cloud/actions/${action}`, {
      method: "POST",
      body,
    });
    if (current !== epoch || hostId !== id.value) return false;
    success.value = typeof result.msg === "string" ? result.msg : "操作已提交";
    await load(selected.value);
    return true;
  } catch (failure) {
    if (current === epoch) {
      error.value = errorMessage(failure);
      if (
        failure instanceof ApiError &&
        (failure.payload.second_verify ||
          (failure.payload.data &&
            typeof failure.payload.data === "object" &&
            "second_verify" in failure.payload.data))
      )
        verify.value = true;
    }
    return false;
  } finally {
    if (mutation === mutationEpoch) busy.value = false;
  }
}
async function createSnapshot() {
  const action = snapshot.kind === "backup" ? "createBackup" : "createSnap";
  if (!snapshot.id || !snapshot.name.trim()) return;
  await act(
    action,
    { id: Number(snapshot.id), name: snapshot.name.trim() },
    `确认创建${snapshot.kind === "backup" ? "备份" : "快照"}？任务可能占用磁盘资源。`,
  );
}
function snapshotKind(row: Row) {
  return row.type === "backup" ? "backup" : row.type === "snap" ? "snap" : null;
}
async function snapshotAction(row: Row, restore: boolean) {
  const kind = snapshotKind(row);
  if (!kind) return;
  const backup = kind === "backup",
    action = restore
      ? backup
        ? "restoreBackup"
        : "restoreSnap"
      : backup
        ? "deleteBackup"
        : "deleteSnap";
  await act(
    action,
    { id: Number(row.id) },
    restore
      ? `确认恢复“${text(row.name)}”？现有磁盘数据将被覆盖，请先备份。`
      : `确认删除“${text(row.name)}”？此操作无法撤销。`,
  );
}
async function showRules(row: Row) {
  groupId.value = String(row.id);
  rules.value = null;
  ruleLoading.value = true;
  error.value = "";
  const current = ++ruleEpoch,
    hostId = id.value;
  try {
    const result = await request<{ list: Row[] }>(
      `/hosts/${hostId}/cloud/security-groups/${row.id}/rules`,
    );
    if (current === ruleEpoch && hostId === id.value)
      rules.value = result.data.list;
  } catch (failure) {
    if (current === ruleEpoch) error.value = errorMessage(failure);
  } finally {
    if (current === ruleEpoch) ruleLoading.value = false;
  }
}
async function createRule() {
  if (!currentGroup.value) return;
  await act(
    "createSecurityRule",
    { id: Number(groupId.value), ...rule },
    "确认添加此安全组规则？新规则可能影响网络访问。",
  );
}
watch(
  [id, () => props.section ?? route.query.section, () => props.capabilities],
  () => {
    mutationEpoch++;
    busy.value = false;
    success.value = "";
    sections.value = [];
    void load();
  },
  { immediate: true },
);
onBeforeUnmount(() => {
  epoch++;
  ruleEpoch++;
  mutationEpoch++;
  controller?.abort();
});
</script>
<template>
  <header v-if="!embedded" class="ui-page-heading">
    <div>
      <RouterLink class="ui-muted" :to="`/services/${id}`"
        ><ArrowLeft :size="14" /> 服务详情</RouterLink
      >
      <h1 class="ui-page-title">云主机管理</h1>
      <p class="ui-muted">使用当前服务开放的快照、网络和启动配置。</p>
    </div>
    <button
      class="ui-button"
      :disabled="busy || loading"
      @click="load(selected)"
    >
      <RefreshCw :size="14" /> 刷新
    </button>
  </header>
  <nav class="ui-tabs ui-card" v-if="!embedded && sections.length">
    <button
      v-for="section in sections"
      :key="section"
      class="ui-tab"
      :class="{ active: selected === section }"
      :disabled="busy || loading"
      @click="load(section)"
    >
      {{ names[section] }}
    </button>
  </nav>
  <ActionFeedback :error="error" :success="success" /><PageState
    :loading="loading"
    :error="''"
    ><section class="ui-card" v-if="!loading && !error && !sections.length">
      <h2>当前服务没有开放云主机扩展管理</h2>
      <p>可返回服务详情查看该模块支持的操作。</p>
    </section>
    <section class="ui-card cloud-panel" v-if="data">
      <div class="ui-section-heading">
        <h2>{{ names[selected] }}</h2>
        <button
          v-if="embedded"
          class="ui-button"
          :disabled="busy || loading"
          @click="load(selected)"
        >
          <RefreshCw :size="14" /> 刷新
        </button>
      </div>
      <p v-if="!auth.can('manageproducts')" class="ui-notice">
        当前子账户可查看配置，修改需要产品管理权限。
      </p>
      <template v-if="selected === 'snapshot'"
        ><p class="ui-muted">
          快照配额：{{ data.snap_num ?? "由服务端管理" }}；备份配额：{{
            data.backup_num ?? "由服务端管理"
          }}
        </p>
        <div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>名称</th>
                <th>类型</th>
                <th>状态</th>
                <th>创建时间</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="text(row.id)">
                <td>{{ row.name }}</td>
                <td>
                  {{
                    snapshotKind(row) === "backup"
                      ? "备份"
                      : snapshotKind(row) === "snap"
                        ? "快照"
                        : row.type || "未知类型"
                  }}
                </td>
                <td>{{ row.status ?? "—" }}</td>
                <td>{{ date(row.create_time) }}</td>
                <td>
                  <div class="ui-actions">
                    <button
                      v-if="
                        snapshotKind(row) &&
                        can(
                          row.type === 'backup'
                            ? 'restoreBackup'
                            : 'restoreSnap',
                        )
                      "
                      class="ui-button"
                      :disabled="busy"
                      @click="snapshotAction(row, true)"
                    >
                      恢复</button
                    ><button
                      v-if="
                        snapshotKind(row) &&
                        can(
                          row.type === 'backup' ? 'deleteBackup' : 'deleteSnap',
                        )
                      "
                      class="ui-button ui-button--danger"
                      :disabled="busy"
                      @click="snapshotAction(row, false)"
                    >
                      删除
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td colspan="5" class="ui-empty">暂无快照或备份</td>
              </tr>
            </tbody>
          </table>
        </div>
        <form
          class="cloud-form"
          v-if="
            (can('createSnap') && data.support_snap) ||
            (can('createBackup') && data.support_backup)
          "
          @submit.prevent="createSnapshot"
        >
          <label class="ui-field"
            >类型<select v-model="snapshot.kind" class="ui-input">
              <option
                v-if="can('createSnap') && data.support_snap"
                value="snap"
              >
                快照
              </option>
              <option
                v-if="can('createBackup') && data.support_backup"
                value="backup"
              >
                备份
              </option>
            </select></label
          ><label class="ui-field"
            >磁盘<select v-model="snapshot.id" class="ui-input" required>
              <option
                v-for="disk in data.disk"
                :key="text(disk.id)"
                :value="disk.id"
              >
                {{ disk.name || `磁盘 #${disk.id}` }} {{ disk.size }}
              </option>
            </select></label
          ><label class="ui-field"
            >名称<input
              v-model="snapshot.name"
              class="ui-input"
              required
              maxlength="100" /></label
          ><button
            class="ui-button ui-button--primary"
            :disabled="busy || !snapshot.id || !snapshot.name.trim()"
          >
            创建
          </button>
        </form></template
      >
      <template v-else-if="selected === 'security_groups'"
        ><p class="ui-muted">当前绑定：{{ text(data.used) }}</p>
        <div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>名称</th>
                <th>说明</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="text(row.id)">
                <td>{{ row.name }}</td>
                <td>{{ row.description || "—" }}</td>
                <td>
                  <div class="ui-actions">
                    <button
                      class="ui-button"
                      :disabled="busy || ruleLoading"
                      @click="showRules(row)"
                    >
                      查看规则</button
                    ><button
                      v-if="can('linkSecurityGroup')"
                      class="ui-button"
                      :disabled="busy"
                      @click="
                        act(
                          'linkSecurityGroup',
                          { id: Number(row.id) },
                          `确认将服务绑定到安全组“${text(row.name)}”？请确保新规则允许当前连接。`,
                        )
                      "
                    >
                      绑定</button
                    ><button
                      v-if="can('delSecurityGroup')"
                      class="ui-button ui-button--danger"
                      :disabled="busy"
                      @click="
                        act(
                          'delSecurityGroup',
                          { id: Number(row.id) },
                          `确认删除安全组“${text(row.name)}”？`,
                        )
                      "
                    >
                      删除
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td colspan="3" class="ui-empty">暂无可用安全组</td>
              </tr>
            </tbody>
          </table>
        </div>
        <form
          v-if="can('createSecurityGroup')"
          class="cloud-form"
          @submit.prevent="
            act('createSecurityGroup', { ...group }, '确认创建此安全组？')
          "
        >
          <label class="ui-field"
            >名称<input
              v-model="group.name"
              class="ui-input"
              maxlength="100"
              required /></label
          ><label class="ui-field"
            >说明<input
              v-model="group.description"
              class="ui-input"
              maxlength="100" /></label
          ><button
            class="ui-button ui-button--primary"
            :disabled="busy || !group.name.trim()"
          >
            创建安全组
          </button>
        </form>
        <section v-if="groupId" class="cloud-rules">
          <h3>{{ currentGroup?.name }} · 规则</h3>
          <p v-if="ruleLoading" role="status">正在读取安全规则…</p>
          <div class="ui-table-wrap" v-if="rules">
            <table class="ui-table">
              <thead>
                <tr>
                  <th>方向</th>
                  <th>协议 / 端口</th>
                  <th>IP 范围</th>
                  <th>动作 / 优先级</th>
                  <th>说明</th>
                  <th>操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in rules" :key="text(row.id)">
                  <td>{{ row.direction }}</td>
                  <td>
                    {{ row.protocol }} /
                    {{
                      row.port ||
                      `${row.start_port ?? ""}-${row.end_port ?? ""}`
                    }}
                  </td>
                  <td>
                    {{ row.ip || `${row.start_ip ?? ""}-${row.end_ip ?? ""}` }}
                  </td>
                  <td>{{ row.action }} / {{ row.priority }}</td>
                  <td>{{ row.description }}</td>
                  <td>
                    <button
                      v-if="can('delSecurityRule')"
                      class="ui-button ui-button--danger"
                      :disabled="busy"
                      @click="
                        act(
                          'delSecurityRule',
                          { id: Number(row.id), group: Number(groupId) },
                          '确认删除此网络规则？',
                        )
                      "
                    >
                      删除
                    </button>
                  </td>
                </tr>
                <tr v-if="!rules.length">
                  <td colspan="6" class="ui-empty">暂无规则</td>
                </tr>
              </tbody>
            </table>
          </div>
          <form
            v-if="rules && can('createSecurityRule')"
            class="rule-form"
            @submit.prevent="createRule"
          >
            <label class="ui-field"
              >方向<input
                class="ui-input"
                v-model="rule.direction"
                maxlength="32"
                required
                placeholder="使用设备规则中的方向值" /></label
            ><label class="ui-field"
              >协议<select class="ui-input" v-model="rule.protocol">
                <option
                  v-for="protocol in data.protocols"
                  :key="protocol.value"
                  :value="protocol.value"
                >
                  {{ protocol.name }}
                </option>
              </select></label
            ><label class="ui-field"
              >端口 / 范围<input
                class="ui-input"
                v-model="rule.port"
                placeholder="22 或 1000-2000" /></label
            ><label class="ui-field"
              >IP / CIDR<input
                class="ui-input"
                v-model="rule.ip"
                required
                placeholder="0.0.0.0/0" /></label
            ><label class="ui-field"
              >起始端口<input
                class="ui-input"
                type="number"
                v-model.number="rule.start_port"
                min="0"
                max="65535" /></label
            ><label class="ui-field"
              >结束端口<input
                class="ui-input"
                type="number"
                v-model.number="rule.end_port"
                min="0"
                max="65535" /></label
            ><label class="ui-field"
              >起始 IP<input class="ui-input" v-model="rule.start_ip" /></label
            ><label class="ui-field"
              >结束 IP<input class="ui-input" v-model="rule.end_ip" /></label
            ><label class="ui-field"
              >优先级<input
                class="ui-input"
                type="number"
                v-model.number="rule.priority"
                min="0"
                max="1000"
                required /></label
            ><label class="ui-field"
              >策略<input
                class="ui-input"
                v-model="rule.action"
                maxlength="32"
                required
                placeholder="使用设备规则中的策略值" /></label
            ><label class="ui-field"
              >说明<input
                class="ui-input"
                v-model="rule.description"
                maxlength="255" /></label
            ><button class="ui-button ui-button--primary" :disabled="busy">
              添加规则
            </button>
          </form>
        </section></template
      >
      <template v-else-if="selected === 'setting'"
        ><dl class="ui-description">
          <dt>当前 ISO</dt>
          <dd>{{ data.iso_name || data.iso || "未挂载" }}</dd>
          <dt>启动顺序</dt>
          <dd>{{ data.bootorder || "未提供" }}</dd>
        </dl>
        <form
          class="cloud-form"
          v-if="can('mountIso') || can('unmountIso')"
          @submit.prevent="
            act(
              'mountIso',
              { id: iso },
              '确认挂载所选 ISO？如需停机请先完成停机。',
            )
          "
        >
          <label class="ui-field"
            >ISO 镜像<select v-model="iso" class="ui-input" required>
              <option
                v-for="image in data.iso2"
                :key="text(image.id)"
                :value="image.id"
              >
                {{ image.name }}
              </option>
            </select></label
          ><button
            v-if="can('mountIso')"
            class="ui-button"
            :disabled="busy || !iso"
          >
            挂载 ISO</button
          ><button
            v-if="can('unmountIso')"
            type="button"
            class="ui-button"
            :disabled="busy || !data.iso"
            @click="act('unmountIso', { id: data.iso }, '确认卸载当前 ISO？')"
          >
            卸载 ISO
          </button>
        </form>
        <form
          class="cloud-form"
          v-if="can('setBootOrder')"
          @submit.prevent="
            act(
              'setBootOrder',
              { id: boot },
              '确认修改启动顺序？变更通常在下次启动生效。',
            )
          "
        >
          <label class="ui-field"
            >启动顺序<input
              class="ui-input"
              v-model="boot"
              required
              maxlength="32"
              pattern="[A-Za-z0-9_,;\-]+"
              placeholder="使用设备支持的启动顺序值" /></label
          ><button class="ui-button" :disabled="busy || !boot">
            保存启动顺序
          </button>
        </form>
        <button
          v-if="can('exitRescue')"
          class="ui-button ui-button--danger"
          :disabled="busy"
          @click="act('exitRescue', {}, '确认退出救援模式并按正常系统启动？')"
        >
          退出救援模式
        </button></template
      >
      <template v-else-if="selected === 'nat_acl'"
        ><p class="ui-muted">外网地址：{{ data.nat_host_ip || "未提供" }}</p>
        <div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>名称</th>
                <th>外部端口</th>
                <th>内部端口</th>
                <th>协议</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="text(row.id)">
                <td>{{ row.name }}</td>
                <td>{{ row.ext_port }}</td>
                <td>{{ row.int_port }}</td>
                <td>{{ protocolLabel(row.protocol) }}</td>
                <td>
                  <button
                    v-if="can('delNatAcl')"
                    class="ui-button ui-button--danger"
                    :disabled="busy"
                    @click="
                      act(
                        'delNatAcl',
                        { id: Number(row.id) },
                        '确认删除此 NAT 转发？相关连接将失效。',
                      )
                    "
                  >
                    删除
                  </button>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td colspan="5" class="ui-empty">暂无 NAT 转发</td>
              </tr>
            </tbody>
          </table>
        </div>
        <form
          class="cloud-form"
          v-if="can('addNatAcl')"
          @submit.prevent="
            act('addNatAcl', { ...natAcl }, '确认创建此 NAT 转发？')
          "
        >
          <label class="ui-field"
            >名称<input
              class="ui-input"
              v-model="natAcl.name"
              maxlength="100"
              required /></label
          ><label class="ui-field"
            >外部端口（0 自动）<input
              type="number"
              class="ui-input"
              v-model.number="natAcl.ext_port"
              min="0"
              max="65535"
              required /></label
          ><label class="ui-field"
            >内部端口<input
              type="number"
              class="ui-input"
              v-model.number="natAcl.int_port"
              min="1"
              max="65535"
              required /></label
          ><label class="ui-field"
            >协议<select class="ui-input" v-model.number="natAcl.protocol">
              <option :value="1">TCP</option>
              <option :value="2">UDP</option>
              <option :value="3">TCP / UDP</option>
            </select></label
          ><button class="ui-button ui-button--primary" :disabled="busy">
            创建转发
          </button>
        </form></template
      >
      <template v-else-if="selected === 'nat_web'"
        ><p class="ui-muted">解析目标：{{ data.nat_host_ip || "未提供" }}</p>
        <div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>域名</th>
                <th>外部端口</th>
                <th>内部端口</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="text(row.id)">
                <td>{{ row.domain }}</td>
                <td>{{ row.ext_port }}</td>
                <td>{{ row.int_port }}</td>
                <td>
                  <button
                    v-if="can('delNatWeb')"
                    class="ui-button ui-button--danger"
                    :disabled="busy"
                    @click="
                      act(
                        'delNatWeb',
                        { id: Number(row.id) },
                        '确认删除此共享建站解析？',
                      )
                    "
                  >
                    删除
                  </button>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td colspan="4" class="ui-empty">暂无共享建站解析</td>
              </tr>
            </tbody>
          </table>
        </div>
        <form
          class="cloud-form"
          v-if="can('addNatWeb')"
          @submit.prevent="
            act('addNatWeb', { ...natWeb }, '确认创建此共享建站解析？')
          "
        >
          <label class="ui-field"
            >域名<input
              class="ui-input"
              v-model="natWeb.domain"
              maxlength="253"
              placeholder="www.example.com"
              required /></label
          ><label class="ui-field"
            >外部端口<input
              type="number"
              class="ui-input"
              v-model.number="natWeb.ext_port"
              min="1"
              max="65535"
              required /></label
          ><label class="ui-field"
            >内部端口<input
              type="number"
              class="ui-input"
              v-model.number="natWeb.int_port"
              min="1"
              max="65535"
              required /></label
          ><button class="ui-button ui-button--primary" :disabled="busy">
            创建解析
          </button>
        </form></template
      >
    </section></PageState
  ><VerificationDialog
    v-if="verify"
    @close="verify = false"
    @verified="
      verify = false;
      success = '验证完成，请重新确认操作';
    "
  />
</template>
<style scoped>
.cloud-panel {
  margin-top: var(--space-6);
}
.cloud-form {
  display: flex;
  align-items: end;
  gap: var(--space-4);
  flex-wrap: wrap;
  margin-top: var(--space-6);
  padding-top: var(--space-5);
  border-top: 1px solid var(--color-border);
}
.cloud-form .ui-field {
  margin: 0;
  flex: 1;
  min-width: 10rem;
}
.cloud-rules {
  margin-top: var(--space-6);
  padding-top: var(--space-5);
  border-top: 1px solid var(--color-border);
}
.rule-form {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--space-4);
  margin-top: var(--space-5);
}
.rule-form .ui-field {
  margin: 0;
}
@media (max-width: 700px) {
  .rule-form {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .cloud-form {
    display: grid;
    grid-template-columns: 1fr 1fr;
  }
}
@media (max-width: 450px) {
  .rule-form,
  .cloud-form {
    grid-template-columns: 1fr;
  }
}
</style>
