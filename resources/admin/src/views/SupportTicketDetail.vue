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
    i = (a("96cf"), a("1da1")),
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
        getTicketHosts: function (t) {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.search.search_all = t ? 1 : 0, a.next = 3, Object(l["o"])(e.search);
                case 3:
                  r = a.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.ticketDetailHosts = n.hosts, e.total = n.total);
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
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
        closeTicketHandleClick: function (t, e) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  if (4 !== t || "confirm" !== e) {
                    r.next = 4;
                    break;
                  }
                  a.$confirm(a.$lang.close_work_order_confirm, a.$lang.hint, {
                    confirmButtonText: a.$lang.confirm,
                    cancelButtonText: a.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    Object(l["c"])({
                      id: [a.id],
                      status: t
                    }).then(function (t) {
                      var e = t.data;
                      200 === e.status ? (a.$message.success(e.msg), a.getTicketDetail()) : a.$message.error(e.msg);
                    });
                  }).catch(function () {}), r.next = 9;
                  break;
                case 4:
                  return r.next = 6, Object(l["c"])({
                    id: [a.id],
                    status: t
                  });
                case 6:
                  n = r.sent, s = n.data, 200 === s.status ? (a.$message.success(s.msg), a.getTicketDetail()) : a.$message.warning(s.msg);
                case 9:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        tabChange: function (t) {
          "optionsTab" === t.paneName && this.getAddPageInfoList();
        },
        getStatus: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(h["e"])();
                case 2:
                  a = e.sent, r = a.data, 200 === r.status ? (t.statusOptions = r.data, t.noPower = !1) : (t.$message.error(r.msg), t.noPower = !0);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getTicketDetail: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, s, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["m"])(t.id);
                case 2:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    t.related = r.data.ticket, t.replyList = r.data.list, t.associatTableData = r.data.ticket.host, (t.replyList || []).forEach(function (e) {
                      e.showInfo = !0;
                    }), n = r.data.customfields, s = [];
                    while (n.length > 0) i = n.splice(0, 2), s.push(i);
                    t.customfields = s, t.replyContent = t.$safeEditorHtml(r.data.user.signature), t.formData = r.data.ticket, t.search.uid = r.data.ticket.uid, t.search.hostid = r.data.ticket.hostid;
                  } else t.$message.error(r.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        // @include ./SupportTicketDetail/ticket-replies.js
        // @include ./SupportTicketDetail/notes-and-reply-management.js
        getTicketHosts: function (t) {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t && (e.search.search_all = 1), a.next = 3, Object(l["o"])(e.search);
                case 3:
                  r = a.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.ticketDetailHosts = n.hosts, e.total = n.total);
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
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
