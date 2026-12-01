<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, nextTick, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { request, errorMessage } from "@/api/http";
import { useResource } from "@/composables/useResource";
import { date, money } from "@/utils/format";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
import Pagination from "@/components/Pagination.vue";
type Row = Record<string, string | number>;
interface Data {
  voucher?: Row[];
  invoices?: Row[];
  voucher_type?: Row[];
  voucher_post?: Row[];
  total?: number;
}
interface Issue {
  title: Record<string, Row[]>;
  post: Row[];
  express: Row[];
  voucher_amount: string;
}
const router = useRouter(),
  tab = ref("list"),
  page = ref(1),
  failure = ref(""),
  success = ref(""),
  busy = ref(false),
  editing = ref(false),
  selected = ref<number[]>([]),
  issueSelection = ref<number[]>([]),
  issue = ref<Issue | null>(null);
const endpoints: Record<string, string> = {
  list: "/vouchers",
  apply: "/vouchers/request",
  titles: "/vouchers/titles",
  addresses: "/vouchers/addresses",
};
const { data, loading, error, reload } = useResource<Data>(
  computed(() => endpoints[tab.value] ?? "/vouchers"),
  computed(() => ({ page: page.value, limit: 20, keywords: "" })),
);
const rows = computed(
  () =>
    data.value?.voucher ??
    data.value?.invoices ??
    data.value?.voucher_type ??
    data.value?.voucher_post ??
    [],
);
const form = ref<Record<string, string | number>>({}),
  typeId = ref(""),
  postId = ref(""),
  expressId = ref("");
watch([page, data], () => {
  selected.value = [];
  issueSelection.value = [];
  issue.value = null;
});
watch(tab, () => {
  page.value = 1;
  editing.value = false;
  issue.value = null;
  selected.value = [];
  failure.value = "";
  success.value = "";
});
const fields = computed(() =>
  tab.value === "titles"
    ? ["title", "tax_id", "bank", "account", "address", "phone"]
    : ["username", "phone", "province", "city", "region", "detail", "post"],
);
const labels: Record<string, string> = {
  title: "发票抬头",
  tax_id: "税务登记号",
  bank: "开户行",
  account: "银行账号",
  address: "公司地址",
  phone: "联系电话",
  username: "收件人",
  province: "省份",
  city: "城市",
  region: "区县",
  detail: "详细地址",
  post: "邮编",
};
function edit(row?: Row) {
  form.value = {
    ...(row ?? {}),
    issue_type: row?.issue_type ?? "person",
    voucher_type: row?.voucher_type ?? "common",
    default: row?.default ?? 0,
  };
  editing.value = true;
  failure.value = "";
}
async function save() {
  busy.value = true;
  failure.value = "";
  try {
    await request(
      tab.value === "titles" ? "/vouchers/title" : "/vouchers/address",
      { method: "POST", body: form.value },
    );
    editing.value = false;
    success.value = "保存成功";
    await reload();
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function remove(row: Row) {
  const originalTab=tab.value
  if(busy.value || !(await confirmAction({title:originalTab==='titles'?'删除发票抬头':'删除收件地址',message:`确认删除记录 #${row.id}？`,detail:'删除后需要重新添加；已用于发票的记录仍由服务器校验是否可删除。',confirmLabel:'删除记录',tone:'danger'})))return
  if(busy.value||tab.value!==originalTab)return
  busy.value = true;
  failure.value = "";
  try {
    await request(
      tab.value === "titles" ? "/vouchers/title" : "/vouchers/address",
      { method: "DELETE", body: { id: row.id } },
    );
    await reload();
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function prepare() {
  if (busy.value || loading.value || !selected.value.length) return;
  const ids = selected.value.filter((id) =>
    rows.value.some((row) => Number(row.id) === id),
  );
  if (ids.length !== selected.value.length) {
    failure.value = "账单列表已变化，请重新选择";
    selected.value = [];
    return;
  }
  busy.value = true;
  failure.value = "";
  try {
    issue.value = (
      await request<Issue>("/vouchers/issue", { query: { invoice_ids: ids } })
    ).data;
    issueSelection.value = [...ids];
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function submit() {
  if (
    !issue.value ||
    !issueSelection.value.length ||
    busy.value ||
    loading.value
  )
    return;
  if (
    issueSelection.value.length !== selected.value.length ||
    !issueSelection.value.every(
      (id) =>
        selected.value.includes(id) &&
        rows.value.some((row) => Number(row.id) === id),
    )
  ) {
    failure.value = "所选账单已变化，请重新确认开票";
    issue.value = null;
    return;
  }
  busy.value = true;
  failure.value = "";
  try {
    const r = await request<{ invoice_id: number }>("/vouchers/issue", {
      method: "POST",
      body: {
        invoice_ids: issueSelection.value,
        type_id: Number(typeId.value),
        post_id: Number(postId.value),
        express_id: Number(expressId.value),
      },
    });
    if (r.status === 1001) {
      issue.value = null;
      tab.value = "list";
      await nextTick();
      await reload();
      success.value = "开票申请已提交";
    } else if (r.data?.invoice_id)
      await router.push(`/payment/${r.data.invoice_id}`);
    else throw new Error("接口缺少开票费用账单，请刷新确认申请状态");
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <header class="ui-page-heading">
    <h1 class="ui-page-title">发票管理</h1>
    <button
      v-if="tab === 'titles' || tab === 'addresses'"
      class="ui-button ui-button--primary"
      @click="edit()"
    >
      新增{{ tab === "titles" ? "抬头" : "地址" }}
    </button>
  </header>
  <section class="ui-card">
    <div class="ui-tabs">
      <button
        v-for="(label, key) in {
          list: '开票记录',
          apply: '申请开票',
          titles: '发票抬头',
          addresses: '收件地址',
        }"
        :key="key"
        class="ui-tab" :class="{ active: tab === key }"
        @click="tab = key"
      >
        {{ label }}
      </button>
    </div>
    <ActionFeedback :error="failure" :success="success" />
    <form class="ui-form ui-stack" v-if="editing" @submit.prevent="save">
      <label v-if="tab === 'titles'" class="ui-field"
        >抬头类型<select v-model="form.issue_type" class="ui-input">
          <option value="person">个人</option>
          <option value="company">公司</option>
        </select></label
      ><label
        v-for="field in fields.filter(
          (f) =>
            tab !== 'titles' || form.issue_type === 'company' || f === 'title',
        )"
        :key="field"
        class="ui-field"
        >{{ labels[field]
        }}<input
          v-model="form[field]"
          class="ui-input"
          :required="
            [
              'title',
              'username',
              'province',
              'city',
              'region',
              'detail',
            ].includes(field) ||
            (field === 'tax_id' && form.issue_type === 'company')
          "
          maxlength="100" /></label
      ><label
        v-if="tab === 'titles' && form.issue_type === 'company'"
        class="ui-field"
        >发票类型<select v-model="form.voucher_type" class="ui-input">
          <option value="common">增值税普通发票</option>
          <option value="dedicated">增值税专用发票</option>
        </select></label
      ><label v-if="tab === 'addresses'" class="ui-field"
        >默认地址<select v-model="form.default" class="ui-input">
          <option :value="0">否</option>
          <option :value="1">是</option>
        </select></label
      >
      <div class="ui-actions">
        <button
          type="submit"
          class="ui-button ui-button--primary"
          :disabled="busy"
        >
          保存</button
        ><button type="button" class="ui-button" @click="editing = false">
          取消
        </button>
      </div>
    </form>
    <PageState
      v-else
      :loading="loading"
      :error="error"
      :empty="!rows.length"
      @retry="reload"
      ><div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th v-if="tab === 'apply'">选择</th>
              <th>
                {{
                  tab === "addresses"
                    ? "收件人"
                    : tab === "titles"
                      ? "抬头"
                      : "编号"
                }}
              </th>
              <th>
                {{
                  tab === "addresses"
                    ? "地址"
                    : tab === "titles"
                      ? "类型 / 税号"
                      : "金额"
                }}
              </th>
              <th>{{ tab === "list" ? "状态" : "详情" }}</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td v-if="tab === 'apply'">
                <input
                  v-model="selected"
                  type="checkbox"
                  :value="Number(row.id)"
                  :aria-label="`选择账单${row.id}`"
                />
              </td>
              <td>{{ row.title || row.username || `#${row.id}` }}</td>
              <td v-if="tab === 'addresses'">
                {{ row.province }} {{ row.city }} {{ row.region }}
                {{ row.detail }}
              </td>
              <td v-else-if="tab === 'titles'">
                {{ row.issue_type_zh }} {{ row.tax_id }}
              </td>
              <td v-else>
                {{ money(row.invoices_subtotal ?? row.subtotal ?? row.amount) }}
              </td>
              <td>
                {{
                  tab === "list"
                    ? row.status_zh
                    : row.phone || row.voucher_type_zh || date(row.paid_time)
                }}
              </td>
              <td>
                <div
                  class="ui-actions"
                  v-if="tab === 'titles' || tab === 'addresses'"
                >
                  <button class="ui-button" @click="edit(row)">编辑</button
                  ><button
                    class="ui-button"
                    :disabled="busy"
                    @click="remove(row)"
                  >
                    删除
                  </button>
                </div>
                <RouterLink
                  v-if="row.invoice_id"
                  :to="`/billing/${row.invoice_id}`"
                  >费用账单</RouterLink
                >
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination
        v-model:page="page"
        :limit="20"
        :total="data?.total ?? 0"
      /><button
        v-if="tab === 'apply'"
        class="ui-button ui-button--primary"
        :disabled="!selected.length || busy"
        @click="prepare"
      >
        确认选中账单 ({{ selected.length }})
      </button></PageState
    >
    <form v-if="issue" class="ui-form ui-stack" @submit.prevent="submit">
      <h2>确认开票与寄送</h2>
      <label class="ui-field"
        >发票抬头<select class="ui-input" v-model="typeId" required>
          <option value="">请选择</option>
          <template v-for="(group, key) in issue.title" :key="key"
            ><option v-for="title in group" :key="title.id" :value="title.id">
              {{ title.title }}
            </option></template
          >
        </select></label
      ><label class="ui-field"
        >收件地址<select class="ui-input" v-model="postId" required>
          <option value="">请选择</option>
          <option
            v-for="address in issue.post"
            :key="address.id"
            :value="address.id"
          >
            {{ address.province }} {{ address.city }} {{ address.region }}
          </option>
        </select></label
      ><label class="ui-field"
        >寄送方式<select class="ui-input" v-model="expressId" required>
          <option value="">请选择</option>
          <option
            v-for="express in issue.express"
            :key="express.id"
            :value="express.id"
          >
            {{ express.name }} — {{ money(express.price) }}
          </option>
        </select></label
      >
      <p>开票费用 {{ money(issue.voucher_amount) }}，邮费另计。</p>
      <button class="ui-button ui-button--primary" :disabled="busy">
        提交开票申请
      </button>
    </form>
  </section>
</template>
