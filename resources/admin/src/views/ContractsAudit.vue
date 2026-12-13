<template>
<div class="contract-list">
  <h2>{{ $lang.contract_list }}</h2>
  <div class="search-box">
    <div>
      <span class="search-label">{{ $lang.product_status }}：</span>
      <el-select :placeholder="$lang.please_choose" size="small" @change="getData" v-model="formData.domainstatus">
        <el-option v-for="(t, e, r) in domainstatusList" :key="r" :label="t" :value="e"></el-option>
      </el-select>
    </div>
    <div>
      <span class="search-label">{{ $lang.contract_status }}：</span>
      <el-select :placeholder="$lang.please_choose" size="small" @change="getData" v-model="formData.status">
        <el-option :label="$lang.all" :value="void 0"></el-option>
        <el-option v-for="(t, e) in statusList" :key="e" :label="t" :value="e"></el-option>
      </el-select>
    </div>
  </div>
  <el-table style="width: 100%" :data="tableData" border="" @selection-change="selectionChange">
    <el-table-column type="selection" width="55" align="center" :selectable="handleSelectable"></el-table-column>
    <el-table-column prop="id" label="ID" align="center"></el-table-column>
    <el-table-column prop="username" :label="$lang.client" align="center">
      <template slot-scope="{ row: r }">
        <router-link v-if="r.username" slot="reference" :to='{   path: "/customer-view/abstract",   query: {     id: r.uid   } }'>
          <el-link>{{ r.username }}</el-link>
        </router-link>
        <div class="sub-color pd-5">{{ r.companyname }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="name" :label="$lang.product_info" align="center">
      <template slot-scope="{ row: r }">
        <div v-if="r.hostid">
          <router-link :to='{   name: "productInnerpage",   query: {     id: r.uid,     hid: r.hostid   } }'>
            <el-link>
              <div class="pd-5">{{ r.name }}</div>
            </el-link>
          </router-link>
          <div class="sub-color pd-5">{{ r.domain }}&#32;{{ r.dedicatedip }}</div>
        </div>
        <div v-else>
          <span>-</span>
        </div>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.payment_time" prop="paid_time" align="center">
      <template slot-scope="{ row: a }">&#32;{{ a.paid_time ? $moment(1e3 * a.paid_time).format("YYYY-MM-DD HH:mm:ss") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="domainstatus_zh" :label="$lang.product_status" align="center">
      <template slot-scope="{ row: r }">
        <div v-if="$valIsNull(r.domainstatus_zh)"> - </div>
        <div v-else :style="{   color: r.domainstatus_zh.color }">&#32;{{ r.domainstatus_zh.name }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="status_zh" :label="$lang.contract_status" align="center"></el-table-column>
    <el-table-column :label="$lang.operation" width="200">
      <template slot-scope="{ row: r }">
        <el-link v-if="0 !== r.status" type="primary" @click="handleView(r.id, r.status)">{{ $lang.view_download }}</el-link>
        <el-link v-if="1 == r.status || 3 == r.status || 4 == r.status" type="primary" @click="handleIsMail(r)">{{ $lang.mail_management }}</el-link>
        <el-link v-if="2 == r.status &amp;&amp; 0 == r.force" type="primary" @click="handleInvalid(r.id)">{{ $lang.to_void }}</el-link>
      </template>
    </el-table-column>
  </el-table>
  <div class="mt-10">
    <el-pagination layout="total, sizes, prev, pager, next, jumper" :current-page="formData.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="formData.limit" :total="formData.total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  </div>
  <div>
    <span style="font-size: 12px; color: #333">{{ $lang.selected }}{{ ids.length }}{{ $lang.contracts }}</span>
    <div class="mt-10">
      <el-button type="primary" :disabled="0 == ids.length" size="small" @click="contractCancel">{{ $lang.void_contract }}</el-button>
    </div>
  </div>
  <el-dialog :title="$lang.mail_management" :visible="mailDialogVisible" width="30%" @update:visible="mailDialogVisible = $event" @closed="handleCreateClosed()">
    <el-form ref="emailForm" :model="mailDialogForm" size="small" label-position="right" label-width="100px">
      <el-form-item :label='$lang.contract_id + ":"'>
        <span>{{ mailDialogForm.id }}</span>
      </el-form-item>
      <el-form-item :label='$lang.product_info + ":"'>
        <span>{{ mailDialogForm.name ? mailDialogForm.name : "-" }}</span>
      </el-form-item>
      <el-form-item :label='$lang.recipient_name + ":"'>
        <span>{{ mailDialogForm.username }}</span>
      </el-form-item>
      <el-form-item :label='$lang.phone + ":"'>
        <span>{{ mailDialogForm.phone }}</span>
      </el-form-item>
      <el-form-item :label='$lang.receiving_address + ":"'>
        <span>{{ mailDialogForm.detail }}</span>
      </el-form-item>
      <el-form-item :label='$lang.mail_or_not + ":"'>
        <el-select :placeholder="$lang.select_mail_or_not" size="small" v-model="mailDialogForm.is_post">
          <el-option :label="$lang.yes" :value="1"></el-option>
          <el-option :label="$lang.fou" :value="0"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label='$lang.courier_services_company + ":"'>
        <el-input style="width: 80%" :placeholder="$lang.enter_name_express_company" v-model="mailDialogForm.express_company"></el-input>
      </el-form-item>
      <el-form-item :label='$lang.courier_number + ":"'>
        <el-input style="width: 80%" :placeholder="$lang.input_express_number" v-model="mailDialogForm.express_order"></el-input>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" @click="emailManage">{{ $lang.confirm }}</el-button>
      <el-button @click="mailDialogVisible = false">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 4cdc in js/taskQueue~31ecd969.cd10ea73.js:1:579
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("99af"), a("d81d"), a("b0c0"), a("a9e3"), a("ac1f"), a("1276")),
    s = a("a27e");
  function c(t) {
    return Object(s["a"])({
      url: "contract/contract",
      method: "get",
      params: t
    });
  }
  function i(t) {
    return Object(s["a"])({
      url: "contract/download/".concat(t)
    });
  }
  function l(t) {
    return Object(s["a"])({
      url: "contract/contract_page",
      method: "get",
      params: t
    });
  }
  function u(t, e) {
    return Object(s["a"])({
      url: "contract/contract_page/".concat(t),
      method: "POST",
      data: e
    });
  }
  function d(t) {
    return Object(s["a"])({
      url: "contract/cancel",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(s["a"])({
      url: "contract/cancel_post/".concat(t.id),
      method: "post",
      data: t
    });
  }
  function p(t) {
    return Object(s["a"])({
      url: "contract/contract/".concat(t.id),
      method: "post",
      data: t
    });
  }
  var f = {
      metaInfo: {
        title: window.zjmf_cw_lang.contract_list
      },
      name: "contractsAudit",
      data: function () {
        return {
          ids: [],
          domainstatusList: {},
          statusList: [],
          mailDialogVisible: !1,
          formData: {
            total: 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            domainstatus: "All",
            status: void 0
          },
          tableData: [],
          mailDialogForm: {
            id: "",
            name: "",
            username: "",
            phone: "",
            address: "",
            is_post: "",
            express_company: "",
            express_order: ""
          }
        };
      },
      mounted: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (t) for (var e in JSON.parse(t)) this.formData[e] = JSON.parse(t)[e];
        this.getData();
      },
      methods: {
        handleCreateClosed: function () {
          this.mailDialogForm = {
            id: "",
            name: "",
            username: "",
            phone: "",
            address: "",
            is_post: "",
            express_company: "",
            express_order: ""
          };
        },
        emailManage: function () {
          var t = this,
            e = this.mailDialogForm,
            a = e.id,
            r = e.is_post,
            n = e.express_company,
            o = e.express_order,
            s = {
              id: a,
              is_post: r,
              express_company: n,
              express_order: o
            };
          p(s).then(function (e) {
            200 == e.data.status ? (t.$message.success(e.data.msg), t.getData(), t.mailDialogVisible = !1) : t.$message.error(e.data.msg);
          });
        },
        cnacelEmail: function (t) {
          var e = this;
          m({
            id: t
          }).then(function (t) {
            200 == t.data.status ? (e.$message.success(t.data.msg), e.getData()) : e.$message.error(t.data.msg);
          });
        },
        contractCancel: function () {
          var t = this;
          this.$confirm("".concat(this.$lang.are_you_sure_void).concat(this.ids.length).concat(this.$lang.contracts, "?"), this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            d({
              ids: t.ids
            }).then(function (e) {
              200 == e.data.status ? (t.$message.success(e.data.msg), t.getData()) : t.$message.error(e.data.msg);
            });
          });
        },
        selectionChange: function (t) {
          this.ids = t.map(function (t) {
            return t.id;
          });
        },
        async handleView(t, e) {
          if (1 == e || 3 == e || 4 == e || 5 == e) {
            const response = await i(t);
            const {data} = response;
            if (200 !== data.status) return this.$message.error(data.msg);
            window.open(data.data.pdf);
            return;
          }
          const detailResponse = await l({id: t});
          const detail = detailResponse.data;
          if (200 !== detail.status) return this.$message.error(detail.msg);
          const pageResponse = await u(t, {id: t, type: 1, content: detail.data.contract.content});
          if (200 !== pageResponse.data.status) return this.$message.error(pageResponse.data.msg);
          const pdfResponse = await i(t);
          if (200 !== pdfResponse.data.status) return this.$message.error(pdfResponse.data.msg);
          window.open(pdfResponse.data.data.pdf);
        },
        getData: function () {
          var t = this;
          this.$urlUpdate(this.formData, location.href, this.$route.query);
          var e = {
            page: this.formData.page,
            limit: this.formData.limit,
            order: this.formData.order,
            sort: this.formData.sort,
            domainstatus: "All" == this.formData.domainstatus ? void 0 : this.formData.domainstatus,
            status: -1 == this.formData.status ? void 0 : this.formData.status
          };
          c(e).then(function (e) {
            200 == e.data.status && (t.formData.total = e.data.data.total, t.domainstatusList = e.data.data.domainstatus, t.statusList = e.data.data.status, t.tableData = e.data.data.contracts);
          });
        },
        handleCurrentChange: function (t) {
          this.formData.page = t, this.getData();
        },
        handleSizeChange: function (t) {
          this.formData.limit = t, this.getData();
        },
        handleIsMail: function (t) {
          this.mailDialogForm.id = t.id, this.mailDialogForm.name = t.name + " " + (t.domain ? t.domain : "") + " " + (t.dedicatedip ? t.dedicatedip : ""), this.mailDialogForm.username = t.username, this.mailDialogForm.phone = t.phone, this.mailDialogForm.detail = t.detail, this.mailDialogForm.is_post = t.is_post, this.mailDialogForm.express_company = t.express_company, this.mailDialogForm.express_order = t.express_order, this.mailDialogVisible = !0;
        },
        async handleInvalid(t) {
          const result = await this.$confirm(this.$lang.are_you_sure_to_void_contract, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).catch(t => t);
          if ("confirm" != result) return this.$message.info(this.$lang.canceled);
          d({ids: [t]}).then(response => {
            200 == response.data.status ? (this.$message.success(response.data.msg), this.getData()) : this.$message.error(response.data.msg);
          });
        },
        handleSelectable: function (t) {
          return 2 == t.status && 0 == t.force;
        }
      }
    },
    _ = f,
    g = (a("b3e2"), a("2877")),
    b = Object(g["a"])(_, r, n, !1, null, "46b7ca75", null);
  e["default"] = b.exports;
}
</script>
