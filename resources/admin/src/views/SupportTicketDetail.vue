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
  <div class="detail_second">
    <el-tabs @tab-click="tabChange" v-model="activeName">
      <el-tab-pane style="width: 99.5%" :label="$lang.add_reply" name="addReplyTab">
        <tinymce-editor ref="replyEditor" @blur="onReplyEditorBlur($event)" @focus="onReplyEditorFocus($event)" @change="onReplyEditorChange($event)" v-model="replyContent"></tinymce-editor>
        <el-col class="mt-10 flex" :span="12">
          <el-button style="margin-right: 10px; height: 33px" size="small" icon="el-icon-edit" type="primary" :loading="btnLoading" @click="replyHandleClick">&#32;{{ $lang.reply }}</el-button>
          <el-button style="margin-right: 10px; height: 33px" size="small" icon="el-icon-edit" type="primary" :loading="racBtnLoding" @click="replyAndCloseHandleClick">&#32;{{ $lang.reply_close_order }}</el-button>
          <el-upload ref="attachment" :action="attachmentAction" :on-success="attachmentSuccessUpload" with-credentials="" multiple="" name="file" accept=".png,.jpg,.gif">
            <el-button size="small" icon="el-icon-upload">{{ $lang.upload_attachment }}</el-button>
          </el-upload>
        </el-col>
      </el-tab-pane>
      <el-tab-pane style="width: 99.5%" :label="$lang.add_remark" name="addRemarksTab">
        <tinymce-editor ref="remarkEditor" class="tinymce" @blur="onRemarkEditorBlur($event)" @focus="onRemarkEditorFocus($event)" @change="onRemarkEditorChange($event)" v-model="remarkContent"></tinymce-editor>
        <el-col class="mt-10" :span="24">
          <el-button size="small" icon="el-icon-edit" type="primary" :loading="btnLoading" @click="addTicketNoteHandleClick">{{ $lang.add_remark }}</el-button>
        </el-col>
      </el-tab-pane>
      <el-tab-pane :label="$lang.option" name="optionsTab">
        <el-form ref="elForm" :model="formData" label-width="100px">
          <el-row :gutter="15">
            <el-row>
              <el-col style="opacity: 0" :md="4" :lg="4" :xl="4">.</el-col>
              <el-col :sm="24" :md="8" :lg="8" :xl="8">
                <el-form-item :label="$lang.department" prop="dptid">
                  <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_department" clearable="" v-model="formData.dptid">
                    <el-option v-for="(t, e) in dptidOptions" :key="e" :label="t.name" :value="t.id"></el-option>
                  </el-select>
                </el-form-item>
              </el-col>
              <el-col :xs="24" :sm="24" :md="8" :lg="8" :xl="8">
                <el-form-item :label="$lang.client_name" prop="uid">
                  <el-autocomplete :style='{   width: "100%" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="formData.username">
                    <template slot-scope="{ item: r }">
                      <el-row>
                        <el-col :span="24">
                          <span style="font-size: 14px">{{ r.username }}</span>
                          <span>{{ r.companyname ? " (" + r.companyname + ")" : "" }}</span>
                          <span>{{ r.id ? " - #" + r.id : "" }}</span>
                        </el-col>
                        <el-col style="margin-top: -10px" :span="24">
                          <span style="font-size: 12px; color: #999">{{ r.email }}</span>
                        </el-col>
                      </el-row>
                    </template>
                  </el-autocomplete>
                </el-form-item>
              </el-col>
            </el-row>
            <el-row>
              <el-col style="opacity: 0" :md="4" :lg="4" :xl="4">.</el-col>
              <el-col :sm="24" :md="8" :lg="8" :xl="8">
                <el-form-item :label="$lang.work_order_title" prop="title">
                  <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_work_order_title" clearable="" v-model="formData.title"></el-input>
                </el-form-item>
              </el-col>
              <el-col :sm="24" :md="8" :lg="8" :xl="8">
                <el-form-item :label="$lang.state" prop="status">
                  <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_state" clearable="" v-model="formData.status">
                    <el-option v-for="(t, e) in statusOptions" :key="e" :style="{   color: t.color }" :label="t.title" :value="t.id"></el-option>
                  </el-select>
                </el-form-item>
              </el-col>
            </el-row>
            <el-row v-for="(e, r) in customfields" :key="r">
              <el-col style="opacity: 0" :md="4" :lg="4" :xl="4">.</el-col>
              <el-col v-for="(child, r) in e" :key="r" :sm="24" :md="8" :lg="8" :xl="8">
                <el-form-item :label="child.fieldname">
                  <el-input :style='{   width: "100%" }' size="small" clearable="" disabled="" v-model="child.value"></el-input>
                </el-form-item>
              </el-col>
            </el-row>
            <el-col class="tac" :span="24">
              <el-form-item>
                <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">&#32;{{ $lang.save_the_changes }}</el-button>
                <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
              </el-form-item>
            </el-col>
          </el-row>
        </el-form>
      </el-tab-pane>
      <el-tab-pane lazy="" :label="$lang.product_info" name="productInfo">
        <ticketTable :uid="search.uid" :hostid="search.hostid"></ticketTable>
      </el-tab-pane>
    </el-tabs>
  </div>
  <div class="detail_third">
    <el-table v-if="associatTableData.length" class="mb-10" style="width: 100%" :data="associatTableData">
      <el-table-column prop="productname" :label="$lang.related_product" width="180">
        <template slot-scope="{ row: r }">
          <el-col>
            <router-link :to='{   name: "productInnerpage",   query: {     id: r.uid,     hid: r.id   } }' target="_blank">&#32;{{ r.productname }}&#32;</router-link>
          </el-col>
          <el-col v-if="r.domain" class="second-row">{{ r.domain }}</el-col>
        </template>
      </el-table-column>
      <el-table-column prop="amount" :label="$lang.sum" width="180">
        <template slot-scope="{ row: r }">
          <el-col>
            <span style="color: #2F54EA">{{ r.amount }}</span>
          </el-col>
          <el-col class="second-row">{{ r.firstpaymentamount }}</el-col>
        </template>
      </el-table-column>
      <el-table-column prop="billingcycle" :label="$lang.payment_period"></el-table-column>
      <el-table-column prop="create_time" :label="$lang.open_time">
        <template slot-scope="{ row: a }">&#32;{{ $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm:ss") }}&#32;</template>
      </el-table-column>
      <el-table-column prop="nextduedate" :label="$lang.expire_date">
        <template slot-scope="{ row: a }">&#32;{{ $moment(1e3 * a.nextduedate).format("YYYY-MM-DD HH:mm:ss") }}&#32;</template>
      </el-table-column>
      <el-table-column prop="domainstatus" :label="$lang.state"></el-table-column>
    </el-table>
    <template v-if="replyList.length">
      <div v-for="(item, r) in replyList" :key="r" class="dialogue" :style="{   background: backgroundColor(item) }">
        <template v-if='"log" !== item.type'>
          <div class="dialogue_head">
            <svg class="icon" aria-hidden="true">
              <use v-if='"管理员" === item.user_type' xlink:href="#icon-fuwudingyue"></use>
              <use v-else xlink:href="#icon-gerenrenzheng"></use>
            </svg>
          </div>
          <div class="dialogue_info">
            <div class="dialogue_info_first">
              <div class="info_first_text">
                <span v-if="item.admin_id &gt; 0" class="dialogue_info_name color-333 fz-14  mr-10">&#32;{{ item.realname ? item.realname : item.user }}</span>
                <router-link v-else :to='{   path: "/customer-view/abstract",   query: {     id: item.uid   } }'>
                  <el-link class="dialogue_info_name color_primary mr-10" style="font-size: 14px !important">&#32;{{ item.realname ? item.realname : item.user }}</el-link>
                </router-link>
                <span class="dialogue_info_type fz-12 color-999 mr-10">{{ item.user_type }}{{ _f("typeFilter")(item.type, that) }}</span>
                <span class="fz-12 color-999 mr-20">{{ item.format_time }}</span>
                <span v-if='"r" === item.type &amp;&amp; item.star &gt; 0'>
                  <el-rate disabled="" :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" v-model="item.star"></el-rate>
                </span>
              </div>
              <div class="info_first_btn">
                <i v-show="item.showInfo &amp;&amp; item.type === 'r'" class="el-icon-edit color_primary" @click='editReplayHandleClick(item.id, item.content, "edit")'></i>
                <i v-if='"t" !== item.type' class="el-icon-delete color_danger" @click="deleteTicketReply(item.id, item.type)"></i>
                <span v-show="!item.showInfo" class="mini__btn_plain" @click='editReplayHandleClick(item.id, item.content, "cancel")'>{{ $lang.cancel }}</span>
                <span v-show="!item.showInfo" class="mini__btn_suc" @click="editTicketReplyHandleClick(item.id, item.type)">{{ $lang.save }}</span>
              </div>
            </div>
            <div class="dialogue_info_second">
              <div v-if="item.showInfo" class="fz-12 color-333">
                <div v-if='"管理员" === item.user_type' style="word-break: break-word; font-family: inherit" v-html="item.content"></div>
                <p v-else style="white-space: pre-wrap; font-family: inherit; word-break: break-all" v-html="item.content"></p>
              </div>
            </div>
            <div v-if="item.showInfo &amp;&amp; item.attachment.length">
              <h4>{{ $lang.attachment }}</h4>
              <div v-for="(r, n) in item.attachment" :key="n">
                <el-link @click="downAttachment(item.id, item.type, n)">{{ _f("imgFilter")(r) }}&#32;</el-link>
              </div>
            </div>
            <div v-else-if="!item.showInfo">
              <tinymce-editor ref="myQuillEditor" :tinymceValue="content" @update:tinymceValue="content = $event" @update:tinymce-value="content = $event" v-model="content"></tinymce-editor>
            </div>
          </div>
        </template>
        <template v-else>
          <div class="dialogue_head">
            <svg class="icon" aria-hidden="true">
              <use xlink:href="#icon-jiaohuanshuju"></use>
            </svg>
          </div>
          <div class="dialogue_info">
            <div class="dialogue_info_first">
              <div class="info_first_text">
                <span class="fz-12 color-999 mr-20">{{ item.format_time }}</span>
              </div>
            </div>
            <div class="dialogue_info_second">
              <div v-if="item.showInfo" class="fz-12 color-333">&#32;{{ item.mode_zh + "：" }}&#32;{{ $lang.by }}<span class="color_primary">{{ item.from || "-" }}</span>&#32;{{ $lang.care_of }}<span class="color_primary">{{ item.to || "-" }}</span></div>
            </div>
            <div v-if="item.remarks" class="dialogue_info_third fz-12 color-333">&#32;{{ $lang.remarks }}：{{ item.remarks }}&#32;</div>
          </div>
        </template>
      </div>
    </template>
  </div>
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
<div>
  <el-table class="mt-10 ticket-host" style="width: 100%" :data="ticketDetailHosts" :row-class-name="tableRowClassName" border="" @sort-change="sortChange">
    <el-table-column prop="productname" :label="$lang.product_service" sortable="">
      <template slot-scope="{ row: r }">
        <router-link class="product" :to='{   name: "productInnerpage",   query: {     id: r.uid,     hid: r.id   } }' target="_blank">
          <el-row>
            <el-col>
              <el-link>{{ r.productname }}</el-link>
            </el-col>
            <el-col>
              <span class="second-row">{{ r.domain }}</span>
            </el-col>
          </el-row>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="amount" :label="$lang.sum" sortable="">
      <template slot-scope="{ row: r }">
        <span v-if='"一次性" === r.billingcycle'>{{ r.firstpaymentamount }}/{{ $lang.onetime }}</span>
        <span v-else-if='"免费" === r.billingcycle'>{{ $lang.free_charge }}</span>
        <span v-else>{{ r.amount }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="billingcycle" :label="$lang.payment_period" sortable=""></el-table-column>
    <el-table-column prop="create_time" :label="$lang.opening_time" sortable="">
      <template slot-scope="{ row: a }">&#32;{{ a.create_time ? $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="nextduedate" :label="$lang.due_time" sortable="">
      <template slot-scope="{ row: a }">&#32;{{ a.nextduedate ? $moment(1e3 * a.nextduedate).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="domainstatus" :label="$lang.state" sortable="">
      <template slot-scope="{ row: r }">
        <span :style="{   color: r.status_color }">{{ r.domainstatus }}</span>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="getTicketHosts(0)" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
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
        ticketReceive: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.receiveLoading = !0, a = {
                    id: t.$route.query.id
                  }, e.next = 4, Object(l["s"])(a);
                case 4:
                  if (r = e.sent, n = r.data, 200 === n.status) {
                    e.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), t.receiveLoading = !1, e.abrupt("return");
                case 10:
                  t.$message.success(n.msg), t.receiveLoading = !1, t.getTicketDetail();
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onOpen: function () {},
        onClose: function () {
          var t = this;
          this.$nextTick(function () {
            t.$refs.transferForm.resetFields(), t.transferVis = !1;
          });
        },
        handelConfirm: function () {
          var t = this;
          this.$refs.transferForm.validate(function () {
            var e = Object(i["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.trDiaLoading = !0, e.next = 5, Object(l["u"])(t.transferFormData);
                  case 5:
                    if (r = e.sent, n = r.data, 200 === n.status) {
                      e.next = 11;
                      break;
                    }
                    return t.$message.error(n.msg), t.trDiaLoading = !1, e.abrupt("return");
                  case 11:
                    t.$message.success(n.msg), t.trDiaLoading = !1, t.onClose(), t.getTicketDetail();
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        clearUid: function () {
          this.formData.uid = "";
        },
        handleSelect: function (t) {
          "notFound" !== t.type && (this.formData.username = t.username, this.formData.uid = t.id);
        },
        handoverItem: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.handoverItemLoading = !0, a = {
                    id: t.$route.query.id
                  }, e.next = 4, Object(l["t"])(a);
                case 4:
                  if (r = e.sent, n = r.data, 200 === n.status) {
                    e.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), t.handoverItemLoading = !1, e.abrupt("return");
                case 10:
                  t.handleOptions = n.data.admins, t.trDptidOptions = n.data.departments, t.transferVis = !0, t.handoverItemLoading = !1;
                case 14:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        querySearchAsync: function (t, e) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(g["f"])(t);
                case 2:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(s.msg), r.abrupt("return");
                case 7:
                  s.data.length ? e(s.data) : (i = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], e(i));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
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
                      e.content = t.HTMLDecode(e.content), e.showInfo = !0;
                    }), n = r.data.customfields, s = [];
                    while (n.length > 0) i = n.splice(0, 2), s.push(i);
                    t.customfields = s, t.replyContent = r.data.user.signature, t.formData = r.data.ticket, t.search.uid = r.data.ticket.uid, t.search.hostid = r.data.ticket.hostid;
                  } else t.$message.error(r.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onReplyEditorReady: function (t) {},
        onReplyEditorBlur: function () {},
        onReplyEditorFocus: function () {},
        onReplyEditorChange: function () {},
        replyHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, i, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  a = Object(s["a"])(t.$refs.attachment.uploadFiles), e.prev = 1, a.s();
                case 3:
                  if ((r = a.n()).done) {
                    e.next = 9;
                    break;
                  }
                  if (n = r.value, "success" == n.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(t.$lang.delete_attachment_submitting));
                case 7:
                  e.next = 3;
                  break;
                case 9:
                  e.next = 14;
                  break;
                case 11:
                  e.prev = 11, e.t0 = e["catch"](1), a.e(e.t0);
                case 14:
                  return e.prev = 14, a.f(), e.finish(14);
                case 17:
                  return t.btnLoading = !0, e.next = 20, Object(l["q"])({
                    id: t.id,
                    content: t.replyContent,
                    attachment: t.attachmentfileList
                  });
                case 20:
                  i = e.sent, o = i.data, 200 === o.status ? (t.getTicketDetail(), t.replyContent = "", t.$message.success(o.msg), t.$refs.attachment.clearFiles(), t.attachmentfileList = [], t.$router.go(-1)) : t.$message.error(o.msg), t.btnLoading = !1;
                case 24:
                case "end":
                  return e.stop();
              }
            }, e, null, [[1, 11, 14, 17]]);
          }))();
        },
        replyAndCloseHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, i, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  a = Object(s["a"])(t.$refs.attachment.uploadFiles), e.prev = 1, a.s();
                case 3:
                  if ((r = a.n()).done) {
                    e.next = 9;
                    break;
                  }
                  if (n = r.value, "success" == n.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(t.$lang.delete_attachment_submitting));
                case 7:
                  e.next = 3;
                  break;
                case 9:
                  e.next = 14;
                  break;
                case 11:
                  e.prev = 11, e.t0 = e["catch"](1), a.e(e.t0);
                case 14:
                  return e.prev = 14, a.f(), e.finish(14);
                case 17:
                  return t.racBtnLoding = !0, e.next = 20, Object(l["q"])({
                    id: t.id,
                    content: t.replyContent,
                    attachment: t.attachmentfileList
                  });
                case 20:
                  i = e.sent, o = i.data, 200 === o.status ? t.closeTicketHandler() : (t.$message.error(o.msg), t.racBtnLoding = !1);
                case 23:
                case "end":
                  return e.stop();
              }
            }, e, null, [[1, 11, 14, 17]]);
          }))();
        },
        closeTicketHandler: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["c"])({
                    id: [t.id]
                  });
                case 2:
                  a = e.sent, r = a.data, 200 === r.status ? t.$router.go(-1) : t.$message.warning(r.msg), t.racBtnLoding = !1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onRemarkEditorReady: function (t) {},
        onRemarkEditorBlur: function () {},
        onRemarkEditorFocus: function () {},
        onRemarkEditorChange: function () {},
        addTicketNoteHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(l["a"])({
                    id: t.id,
                    content: t.remarkContent
                  });
                case 3:
                  a = e.sent, r = a.data, t.$message.success(r.msg), 200 === r.status && (t.getTicketDetail(), t.remarkContent = ""), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getAddPageInfoList: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n, s, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return a = {
                    tid: t.$route.query.tid
                  }, e.next = 3, Object(l["j"])(a);
                case 3:
                  r = e.sent, n = r.data, 200 === n.status ? (t.dptidOptions = n.data.department, t.formData.username = null === (s = n.data) || void 0 === s ? void 0 : s.client.username, t.formData.uid = null === (i = n.data) || void 0 === i ? void 0 : i.client.id, t.uidOptions = n.data.client, t.flagOptions = n.data.client) : t.$message.error(n.msg);
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submitForm: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.formData.id = Number(t.id), t.btnLoading = !0, e.next = 4, Object(l["h"])(t.$qs.stringify(t.formData));
                case 4:
                  a = e.sent, r = a.data, 200 === r.status ? (t.$message.success(r.msg), t.getTicketDetail(), t.getAddPageInfoList(), t.getStatus()) : t.$message.error(r.msg), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        HTMLDecode: function (t) {
          var e = document.createElement("div");
          e.innerHTML = t;
          var a = e.innerText || e.textContent;
          return e = null, a;
        },
        editReplayHandleClick: function (t, e, a) {
          var r = this,
            n = this.replyList;
          this.replyList = [], (n || []).forEach(function (e) {
            "edit" === a ? e.id === t ? e.showInfo = !1 : e.showInfo = !0 : "cancel" === a && (e.showInfo = !0), r.replyList.push(e);
          }), this.content = e;
        },
        editTicketReplyHandleClick: function (t, e) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(l["i"])({
                    id: t,
                    content: a.content,
                    type: e
                  });
                case 2:
                  n = r.sent, s = n.data, 200 === s.status ? (a.$message.success(a.$lang.save_successfully), a.getTicketDetail()) : a.$message.error(s.msg);
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        deleteTicketReply: function (t, e) {
          var a = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s, i, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  if ("r" !== e) {
                    r.next = 8;
                    break;
                  }
                  return r.next = 3, Object(l["e"])({
                    id: t
                  });
                case 3:
                  n = r.sent, s = n.data, 200 === s.status ? a.getTicketDetail() : a.$message.warning(s.msg), r.next = 14;
                  break;
                case 8:
                  if ("n" !== e) {
                    r.next = 14;
                    break;
                  }
                  return r.next = 11, Object(l["d"])({
                    id: t
                  });
                case 11:
                  i = r.sent, o = i.data, 200 === o.status ? a.getTicketDetail() : a.$message.warning(o.msg);
                case 14:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        replyIconHandleClick: function () {
          this.activeName = "addReplyTab";
        },
        showAttachment: function (t) {
          window.open("http://" + t);
        },
        downAttachment: function (t, e, a) {
          var r = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var s, i;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(l["g"])({
                    id: t,
                    type: e,
                    index: a
                  });
                case 2:
                  s = n.sent, i = s.data, 200 !== i.status ? r.$message.error(i.msg) : open(i.data.filename);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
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

<style scoped data-scope="data-v-4b93323c">
::v-deep,:after,:before {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.detail {
  padding: 20px 20px 10px;
}
.mini__btn_plain,.mini__btn_suc {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  height: 20px;
  font-size: 14px;
  color: #fff;
  border-radius: 4px;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  padding: 0 5px;
  cursor: pointer;
  background-color: #03a93a;
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
}
.mini__btn_plain {
  background-color: #fff;
  color: #333;
  border: 1px solid #ccc;
}
.mini__btn_suc {
  margin-left: 12px;
}
.last_reply {
  color: #fff;
  padding: 0 10px;
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  font-size: 12px;
  line-height: 26px;
  background-color: #333;
}
.detail_first,.last_reply {
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  border-radius: 4px;
}
.detail_first {
  min-height: 70px;
  background-color: #fff;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  padding: 0 20px;
  margin-bottom: 10px;
}
.detail_first .first_left_department {
  font-size: 18px;
  color: #333;
  font-weight: 700;
  margin-right: 20px;
}
.detail_first .first_left_title {
  font-size: 20px;
  color: #333;
  font-weight: 700;
  margin-right: 20px;
  line-height: 40px;
}
.detail_second {
  width: 100%;
  background-color: #fff;
  border-radius: 4px;
  padding: 5px 20px 20px;
  margin-bottom: 10px;
}
.detail_third {
  width: 100%;
  background-color: #fff;
  border-radius: 4px;
  padding: 20px;
}
.dialogue {
  width: 100%;
  background-color: #f3f6f9;
  border-radius: 4px;
  padding: 20px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.dialogue:not(:last-child) {
  margin-bottom: 10px;
}
.dialogue .dialogue_head {
  width: 25px;
  min-height: 100%;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: start;
  -ms-flex-pack: start;
  justify-content: flex-start;
  font-size: 23px;
  margin-right: 18px;
}
.dialogue .dialogue_info {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
}
.dialogue .dialogue_info div:not(:last-child) {
  margin-bottom: 5px;
}
.dialogue .dialogue_info .dialogue_info_first {
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.dialogue .dialogue_info .dialogue_info_first .info_first_text,.dialogue .dialogue_info .dialogue_info_first {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.dialogue .dialogue_info .dialogue_info_first .info_first_btn i {
  cursor: pointer;
}
.dialogue .dialogue_info .dialogue_info_first .info_first_btn i:not(:last-child) {
  margin-right: 12px;
}
.dialogue .dialogue_info .dialogue_info_first::v-deep .el-rate__item {
  width: 18px;
}
.dialogue .dialogue_info .dialogue_info_third {
  margin-top: 8px;
}
.fack-link {
  cursor: pointer;
}
.fack-link:hover {
  color: #2e53e9;
  -webkit-box-shadow: inset 0 -1px #2e53e9;
  box-shadow: inset 0 -1px #2e53e9;
}
.text-ellipsis {
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
</style>
