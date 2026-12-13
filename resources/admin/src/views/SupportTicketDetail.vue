<template>
<div class="detail">
  <el-row class="detail_first" type="flex" justify="space-between">
    <span>
      <span class="first_left_department">{{ related.dpt_name }}</span>
      <span class="first_left_title">#{{ tid }} - {{ formData.title }}</span>
    </span>
    <span>
      <span class="mr-10" style="min-width: 70px">
        <el-select v-if="!noPower" class="mr-10" style="width: 150px" size="small" :placeholder="$lang.please_choose" @change="closeTicketHandleClick(formData.status)" v-model="formData.status">
          <el-option v-for="t in statusOptions" :key="t.id" :style="{   color: t.color }" :label="t.title" :value="t.id"></el-option>
        </el-select>
      </span>
      <el-button size="small" @click='closeTicketHandleClick(4, "confirm")'>{{ $lang.shut_down }}</el-button>
      <el-popover v-if="!noPower" placement="top-start" title="" width="200" trigger="hover">
        <el-row>
          <el-col :span="24">{{ $lang.work_order_status_hint }}</el-col>
          <el-col class="tar" :span="24">
            <router-link :to='{   path: "work-order-status" }' target="_blank">
              <el-link type="primary">{{ $lang.set_work_order_status }}</el-link>
            </router-link>
          </el-col>
        </el-row>
        <i class="el-icon-question blue_qus" slot="reference"></i>
      </el-popover>
      <span class="color-999 fz-12">{{ $lang.processing_staff }}：</span>
      <span class="color-333 fz-12 mr-20">{{ related.handle_name || "-" }}</span>
      <el-button v-if="0 === related.handle" size="small" type="danger" plain="" :loading="receiveLoading" @click="ticketReceive">{{ $lang.order_receiving }}&#32;</el-button>
      <el-button v-else-if="4 !== related.status" size="small" type="danger" plain="" :loading="handoverItemLoading" @click="handoverItem">{{ $lang.turn_over_order }}&#32;</el-button>
      <span class="last_reply ml-20">{{ $lang.last_reply_two }}:{{ replyList[0] ? $timeDiff(1e3 * replyList[0].time) : "-" }}</span>
    </span>
  </el-row>
  <!-- @include ./SupportTicketDetail/reply-and-settings-tabs.html -->
  <!-- @include ./SupportTicketDetail/conversation.html -->
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="transferVis" :title="$lang.turn_over_order" width="500px" @update:visible="transferVis = $event" @open="onOpen" @close="onClose">
    <el-form ref="transferForm" :model="transferFormData" :rules="transferRules" size="small" label-width="100px">
      <el-form-item :label="$lang.tranfer_method" prop="mode">
        <el-radio-group class="customRadio" size="medium" v-model="transferFormData.mode">
          <el-radio v-for="(e, r) in modeOptions" :key="r" :label="e.value" :disabled="e.disabled">&#32;{{ e.label }}</el-radio>
        </el-radio-group>
      </el-form-item>
      <el-form-item v-if="0 === transferFormData.mode" :label="$lang.designated_handler" prop="handle">
        <el-select :style='{   width: "100%" }' :placeholder="$lang.select_designated_handler" clearable="" v-model="transferFormData.handle">
          <el-option v-for="(t, e) in handleOptions" :key="e" :label="t.user_login" :value="t.id" :disabled="t.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item v-if="1 === transferFormData.mode" :label="$lang.processing_department" prop="dptid">
        <el-select :style='{   width: "100%" }' :placeholder="$lang.select_processing_department" clearable="" v-model="transferFormData.dptid">
          <el-option v-for="(t, e) in trDptidOptions" :key="e" :label="t.name" :value="t.id" :disabled="t.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.remarks" prop="remarks">
        <el-input :style='{   width: "100%" }' type="textarea" :placeholder="$lang.enter_remarks" :autosize="{   minRows: 4,   maxRows: 4 }" v-model="transferFormData.remarks"></el-input>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button @click="onClose">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="trDiaLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<legacy-template index="1">
<!-- @include ./SupportTicketDetail/related-products.html -->
</legacy-template>

<script>
// Baseline module f1234 in js/SupportTicketDetail~31ecd969.ede2d6c3.js:1:8760
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("4160"), a("a434"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("b85c")),
    o = __adminRender1,
    c = __adminStaticRenderFns1,
    l = a("a200"),
    u = {
      props: {
        uid: {
          type: Number,
          default: 0
        },
        hostid: {
          type: Number,
          default: 0
        }
      },
      data: function () {
        return {
          total: 0,
          search: {
            uid: 0,
            hostid: 0,
            order: "id",
            sort: "desc",
            limit: Number(localStorage.getItem("limit")) || 50,
            page: 1,
            search_all: 0,
            source: "ticket"
          },
          ticketDetailHosts: []
        };
      },
      created: function () {
        this.getTicketHosts();
      },
      mounted: function () {},
      methods: {
        tableRowClassName: function (t) {
          var e = t.row;
          t.rowIndex;
          if (e.related) return "ticket-related";
        },
        sortChange: function (t, e, a) {
          this.search.orderby = t.prop, this.search.sort = "ascending" === t.order ? "asc" : "desc", this.getTicketHosts();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getTicketHosts();
        },
        getTicketHosts: async function (searchAll) {
          this.search.search_all = searchAll ? 1 : 0;
          const {data} = await Object(l["o"])(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.ticketDetailHosts = data.hosts;
            this.total = data.total;
          }
        }
      },
      computed: {},
      watch: {
        uid: {
          handler: function (t) {
            this.search.uid = t;
          },
          immediate: !0
        },
        hostid: {
          handler: function (t) {
            this.search.hostid = t;
          },
          immediate: !0
        }
      }
    },
    d = u,
    m = a("2877"),
    f = Object(m["a"])(d, o, c, !1, null, "e20547b0", null),
    p = f.exports,
    g = a("af9c"),
    h = a("5394"),
    _ = {
      metaInfo: {
        title: window.zjmf_cw_lang.support_work_order
      },
      components: {
        ticketTable: p
      },
      data: function () {
        return {
          that: this,
          customfields: [],
          handoverItemLoading: !1,
          trDiaLoading: !1,
          receiveLoading: !1,
          associatTableData: [],
          related: {
            host: ""
          },
          id: this.$route.query.id,
          tid: this.$route.query.tid,
          statusOptions: [],
          activeName: "addReplyTab",
          replyContent: "",
          remarkContent: "",
          formData: {
            username: "",
            dptid: void 0,
            uid: void 0,
            title: void 0,
            flag: void 0,
            status: void 0,
            cc: void 0
          },
          dptidOptions: [],
          uidOptions: [],
          flagOptions: [],
          replyList: [],
          content: "",
          fieldname: "",
          attachmentAction: this.$baseUrl + "/upload_file",
          attachmentfileList: [],
          btnLoading: !1,
          racBtnLoding: !1,
          noPower: !1,
          ticketDetailHosts: [],
          search: {
            uid: 0,
            hostid: 0,
            order: "id",
            sort: "desc",
            limit: Number(localStorage.getItem("limit")) || 50,
            page: 1,
            search_all: 0,
            source: "ticket"
          },
          total: 0,
          transferVis: !1,
          transferFormData: {
            id: this.$route.query.id,
            mode: 0,
            handle: void 0,
            dptid: void 0,
            remarks: void 0
          },
          transferRules: {
            mode: [{
              required: !0,
              message: this.$lang.tranfer_method_not_empty,
              trigger: "change"
            }],
            handle: [{
              required: !0,
              message: this.$lang.select_designated_handler,
              trigger: "change"
            }],
            dptid: [{
              required: !0,
              message: this.$lang.select_processing_department,
              trigger: "change"
            }],
            remarks: []
          },
          modeOptions: [{
            label: this.$lang.designated_handler,
            value: 0
          }, {
            label: this.$lang.designated_processing_epartment,
            value: 1
          }],
          handleOptions: [],
          trDptidOptions: []
        };
      },
      filters: {
        typeFilter: function (t, e) {
          switch (t) {
            case "t":
              return e.$lang.work_order;
            case "r":
              return e.$lang.reply;
            case "n":
              return e.$lang.remark;
          }
        },
        imgFilter: function (t) {
          var e = t.split("^");
          return e[1];
        }
      },
      methods: {
        goProduct: function (t) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: t.uid,
              hid: t.id
            }
          });
        },
        backgroundColor: function (t) {
          return "管理员" === t.user_type ? "#faf8f1" : "用户" === t.user_type ? "#f3f6f9" : "移交" === t.user_type ? "#ffeccc" : void 0;
        },
        // @include ./SupportTicketDetail/ticket-assignment.js
        attachmentBeforeUpload: function (t) {
          var e = t.size / 1024 / 1024 < 1;
          return e || this.$message.error(this.$lang.file_size_over_one_mb), e;
        },
        attachmentSuccessUpload: function (t, e, a) {
          200 == t.status ? this.attachmentfileList.push(t.data.savename) : (e.status = "error", this.$message.error(t.msg));
        },
        closeTicketHandleClick: async function (status, action) {
          if (status === 4 && action === "confirm") {
            this.$confirm(this.$lang.close_work_order_confirm, this.$lang.hint, {
              confirmButtonText: this.$lang.confirm,
              cancelButtonText: this.$lang.cancel,
              type: "warning"
            }).then(() => {
              Object(l["c"])({id: [this.id], status}).then(({data}) => {
                if (data.status === 200) {
                  this.$message.success(data.msg);
                  this.getTicketDetail();
                } else {
                  this.$message.error(data.msg);
                }
              });
            }).catch(() => {});
            return;
          }
          const {data} = await Object(l["c"])({id: [this.id], status});
          if (data.status === 200) {
            this.$message.success(data.msg);
            this.getTicketDetail();
          } else {
            this.$message.warning(data.msg);
          }
        },
        tabChange: function (t) {
          "optionsTab" === t.paneName && this.getAddPageInfoList();
        },
        getStatus: async function () {
          const {data} = await Object(h["e"])();
          if (data.status === 200) {
            this.statusOptions = data.data;
            this.noPower = false;
          } else {
            this.$message.error(data.msg);
            this.noPower = true;
          }
        },
        getTicketDetail: async function () {
          const {data} = await Object(l["m"])(this.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          const detail = data.data;
          this.related = detail.ticket;
          this.replyList = detail.list;
          this.associatTableData = detail.ticket.host;
          (this.replyList || []).forEach(reply => {
            reply.showInfo = true;
          });
          const fields = detail.customfields;
          const rows = [];
          while (fields.length > 0) rows.push(fields.splice(0, 2));
          this.customfields = rows;
          this.replyContent = this.$safeEditorHtml(detail.user.signature);
          this.formData = detail.ticket;
          this.search.uid = detail.ticket.uid;
          this.search.hostid = detail.ticket.hostid;
        },
        // @include ./SupportTicketDetail/ticket-replies.js
        // @include ./SupportTicketDetail/notes-and-reply-management.js
        getTicketHosts: async function (searchAll) {
          if (searchAll) this.search.search_all = 1;
          const {data} = await Object(l["o"])(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.ticketDetailHosts = data.hosts;
            this.total = data.total;
          }
        },
        sortChange: function (t, e, a) {
          this.search.order = t.prop, "ascending" === t.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getTicketHosts();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getTicketHosts();
        },
        handleCurrentChange: function (t) {
          this.getTicketHosts();
        },
        tableRowClassName: function (t) {
          var e = t.row;
          t.rowIndex;
          if (e.related) return "ticket-related";
        }
      },
      created: function () {
        this.getStatus(), this.getTicketDetail();
      }
    },
    b = _,
    v = (a("7d45"), Object(m["a"])(b, r, n, !1, null, "4b93323c", null));
  e["default"] = v.exports;
}
</script>

<style scoped data-scope="data-v-4b93323c" src="./SupportTicketDetail/ticket-detail.css"></style>
