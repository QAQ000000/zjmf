<template>
<div>
  <h2>{{ $lang.add_work_order }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="addSupportTicketForm" :model="addSupportTicketFormData" :rules="addSupportTicketFormRules" :label-width="labelWidth">
      <div class="add-support-flex">
        <el-form-item :label="$lang.client_name" prop="username">
          <el-autocomplete :style='{   width: "260px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="addSupportTicketFormData.username">
            <template slot-scope="{ item: n }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ n.username }}</span>
                  <span>{{ n.companyname ? " (" + n.companyname + ")" : "" }}</span>
                  <span>{{ n.id ? " - #" + n.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ n.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item :label="$lang.processing_department" prop="dptid">
          <span slot="label">&#32;{{ $lang.processing_department }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.processing_department_hint }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "work-order-dept" }' target="_blank"><el-link type="primary">{{ $lang.set_department }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_department" clearable="" v-model="addSupportTicketFormData.dptid">
            <el-option v-for="(t, e) in deptOptions" :key="e" :label="t.name" :value="t.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.priority" prop="priority">
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_priority" clearable="" v-model="addSupportTicketFormData.priority">
            <el-option v-for="(t, e) in priorityOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
          </el-select>
        </el-form-item>
      </div>
      <el-row>
        <el-col :span="24">
          <el-form-item :label="$lang.work_order_title" prop="title">
            <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_work_order_title" clearable="" v-model="addSupportTicketFormData.title"></el-input>
          </el-form-item>
        </el-col>
      </el-row>
      <el-row>
        <el-col :span="24">
          <el-form-item :label="$lang.work_order_content" prop="content">
            <tinymce-editor ref="myQuillEditor" style="width: 100%" :tinymceValue="addSupportTicketFormData.content" @update:tinymceValue='$set(addSupportTicketFormData, "content", $event)' @update:tinymce-value='$set(addSupportTicketFormData, "content", $event)' v-model="addSupportTicketFormData.content"></tinymce-editor>
            <div v-show="isEditorContentNull" class="el-form-item__error">&#32;{{ $lang.enter_reply_content }}&#32;</div>
          </el-form-item>
        </el-col>
      </el-row>
      <el-row>
        <el-col :span="24">
          <el-form-item :label="$lang.attachment" prop="attachment">
            <el-upload ref="attachment" :file-list="attachmentfileList" :action="attachmentAction" :before-upload="attachmentBeforeUpload" :on-success="attachmentSuccessUpload" with-credentials="" multiple="" name="file">
              <el-button size="small" type="primary" icon="el-icon-upload" :on-error="uploadErr">{{ $lang.click_upload }}</el-button>
              <div class="el-upload__tip" slot="tip">{{ $lang.upload_size_hint }}</div>
            </el-upload>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" icon="el-icon-plus" :loading="btnLoading" @click="openTicketSubmit">{{ $lang.open_order }}&#32;</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" type="primary" @click="cancel">{{ $lang.cancel }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 85e3 in js/AddSupportTicket~f71cff67.480a5ee3.js:1:163
export default function (t, e, r) {
  "use strict";

  r.r(e);
  r("4160");
  r("b0c0");
  r("a9e3");
  r("159b");
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    i = r("af9c"),
    u = r("a200"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.add_work_order
      },
      computed: {
        labelWidth: function () {
          var t = null;
          return t = window.document.body.clientWidth > 768 && "US" === this.$lang.display_flag ? "170px" : window.document.body.clientWidth > 768 ? "100px" : null, t;
        }
      },
      data: function () {
        return {
          uid: Number(this.$route.query.uid),
          id: 0,
          customerObj: null,
          addSupportTicketFormData: {
            username: "",
            uid: void 0,
            email: void 0,
            send: 0,
            cc: void 0,
            title: void 0,
            dptid: void 0,
            priority: "high",
            content: "",
            attachment: ""
          },
          addSupportTicketFormRules: {
            content: [{
              required: !0,
              message: this.$lang.enter_reply_content,
              trigger: "blur"
            }],
            username: [{
              required: !0,
              message: this.$lang.select_client_name,
              trigger: "change"
            }],
            name: [],
            email: [],
            cc: [],
            title: [{
              required: !0,
              message: this.$lang.enter_work_order_title,
              trigger: "blur"
            }],
            dptid: [{
              required: !0,
              message: this.$lang.select_department,
              trigger: "change"
            }],
            priority: []
          },
          customerOptions: [],
          deptOptions: [],
          priorityOptions: [{
            label: this.$lang.high,
            value: "high"
          }, {
            label: this.$lang.centre,
            value: "medium"
          }, {
            label: this.$lang.low,
            value: "low"
          }],
          attachmentAction: this.$baseUrl + "/upload_file",
          attachmentfileList: [],
          editorOption: {
            modules: {
              toolbar: {
                container: [["bold", "italic", "underline", "strike"], ["blockquote"], [{
                  header: 1
                }, {
                  header: 2
                }], [{
                  list: "ordered"
                }, {
                  list: "bullet"
                }], [{
                  indent: "-1"
                }, {
                  indent: "+1"
                }], [{
                  direction: "rtl"
                }], [{
                  size: ["small", !1, "large", "huge"]
                }], [{
                  header: [1, 2, 3, 4, 5, 6, !1]
                }], [{
                  color: []
                }, {
                  background: []
                }], [{
                  font: []
                }], [{
                  align: []
                }], ["clean"]]
              }
            }
          },
          isEditorContentNull: !1,
          btnLoading: !1
        };
      },
      methods: {
        clearUid: function () {
          this.addSupportTicketFormData.uid = "";
        },
        handleSelect: function (t) {
          "notFound" !== t.type && (this.addSupportTicketFormData.username = t.username, this.addSupportTicketFormData.uid = t.id);
        },
        querySearchAsync: async function (query, callback) {
          const { data } = await Object(i["f"])(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        uploadErr: function (t, e, r) {},
        getAddPageInfoList: async function () {
          const { data } = await Object(u["j"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.customerOptions = data.data.client;
          this.deptOptions = data.data.department;
          this.addSupportTicketFormData.dptid = this.deptOptions.length ? this.deptOptions[0].id : undefined;
          (this.customerOptions || []).forEach(customer => {
            if (this.uid === customer.id) {
              this.customerObj = customer;
              this.customerSelectedChange(this.customerObj);
            }
          });
          this.addSupportTicketFormData.content = data.data.user.signature;
        },
        customerSelectedChange: function (t) {
          this.addSupportTicketFormData.uid = t.id, this.addSupportTicketFormData.name = t.username, this.addSupportTicketFormData.email = t.email;
        },
        onEditorReady: function (t) {},
        onEditorBlur: function () {
          "" === this.addSupportTicketFormData.content ? this.isEditorContentNull = !0 : this.isEditorContentNull = !1;
        },
        onEditorFocus: function () {},
        onEditorChange: function () {},
        attachmentBeforeUpload: function (t) {
          var e = t.size / 1024 / 1024 < 10;
          return e || this.$message.error(this.$lang.file_size_over_ten_mb), e;
        },
        attachmentSuccessUpload: function (t, e, r) {
          this.attachmentfileList = r;
        },
        openTicketSubmit: function () {
          this.isEditorContentNull = this.addSupportTicketFormData.content === "";
          this.addSupportTicketFormData.attachment = [];
          (this.attachmentfileList || []).forEach(file => {
            this.addSupportTicketFormData.attachment.push(file.response.data.savename);
          });
          this.$refs.addSupportTicketForm.validate(async valid => {
            if (!valid || this.isEditorContentNull) return false;
            this.btnLoading = true;
            const { data } = await Object(u["b"])(this.addSupportTicketFormData);
            if (data.status === 200) {
              this.$message.success(data.msg);
              if (this.$route.query.uid) {
                this.$router.push({
                  path: "/customer-view/tickets",
                  query: { id: this.$route.query.uid }
                });
                return false;
              }
              this.$router.go(-1);
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        cancel: function () {
          this.$refs.addSupportTicketForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        }
      },
      mounted: function () {
        this.getAddPageInfoList(), this.$route.query.uid && (this.addSupportTicketFormData.username = sessionStorage.getItem("ticketsUsername"), this.addSupportTicketFormData.uid = this.$route.query.uid);
      }
    },
    s = c,
    l = (r("241f"), r("2877")),
    d = Object(l["a"])(s, n, a, !1, null, "1a92f09a", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-1a92f09a">
::v-deep .el-upload-list--text {
  display: inline-block;
}
.add-support-flex {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.el-form {
  padding-right: 10px;
}
</style>
