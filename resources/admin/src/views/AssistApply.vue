<template>
<div>
  <span class="cursor-pointer" @click="goBack"><i class="el-icon-arrow-left"></i> 协查申请 </span>
  <el-form ref="dataForm" :model="formData" :rules="rules" :label-width="labelWidth">
    <el-row :gutter="15">
      <el-col :xs="24">
        <el-form-item label="警官姓名：" prop="police">
          <el-input size="small" placeholder="请输入警官姓名" v-model="formData.police"></el-input>
        </el-form-item>
      </el-col>
      <el-col :xs="24">
        <el-form-item label="执法机构：" prop="agency">
          <el-input size="small" placeholder="请输入执法机构" v-model="formData.agency"></el-input>
        </el-form-item>
      </el-col>
      <el-col :xs="24">
        <el-form-item label="调取IP：" prop="ip">
          <div style="display: flex; align-items: center">
            <el-input class="mr-10" size="small" placeholder="请输入调取IP" @blur="inputBlur" v-model="formData.ip"></el-input>
            <div v-if="alertShow">
              <span v-if="alert">
                <i class="el-icon-circle-check yes-icon"></i>
              </span>
              <span v-else>
                <i class="el-icon-circle-close no-icon" style="color: #fff; background-color: red"></i>
                <span>{{ alertText ? "未在订单中匹配到该IP" : "未选择订单" }}</span>
              </span>
            </div>
          </div>
        </el-form-item>
      </el-col>
      <el-col :xs="24">
        <el-form-item label="邮件地址：" prop="email">
          <el-input size="small" placeholder="请输入内容" v-model="formData.email"></el-input>
        </el-form-item>
      </el-col>
      <el-col :xs="24">
        <el-form-item label="联系电话：" prop="phone">
          <el-input size="small" placeholder="请输入联系电话" v-model="formData.phone"></el-input>
        </el-form-item>
      </el-col>
      <el-col :xs="24">
        <el-form-item label="警官证：">
          <div slot="label">
            <span style="color: #E64A19; margin-right: 4px">*</span>
            <span>警官证：</span>
          </div>
          <el-upload ref="uploadpoliceCard" class="upload-demo" :action="attachmentAction" list-type="picture" :on-success="attachmentSuccessUpload" :on-remove="onRemove" with-credentials="" name="image" accept=".png,.jpg,.gif,.pdf">
            <el-button size="small" type="primary">{{ $lang.upload_pictures }}</el-button>
            <span style="margin-left: 10px; color: #999">支持：jpg、gif、png、pdf</span>
          </el-upload>
        </el-form-item>
      </el-col>
      <el-col :xs="24">
        <el-form-item label="法律文书：">
          <div slot="label">
            <span style="color: #E64A19; margin-right: 4px">*</span>
            <span>法律文书：</span>
          </div>
          <el-upload ref="uploadlaw" class="upload-demo" :action="attachmentAction" list-type="picture" :on-success="attachmentSuccessUploadTwo" :on-remove="onRemoveTwo" with-credentials="" name="image" accept=".png,.jpg,.gif,.pdf">
            <el-button size="small" type="primary">{{ $lang.upload_pictures }}</el-button>
            <span style="margin-left: 10px; color: #999">支持：jpg、gif、png、pdf</span>
          </el-upload>
        </el-form-item>
      </el-col>
    </el-row>
  </el-form>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submit">提交</el-button>
    <el-button size="small" @click="goBack">返回</el-button>
    <el-button size="small" @click="reset">重置</el-button>
  </div>
  <el-dialog title="提示" :visible="DialogVisiable" width="800px" @update:visible="DialogVisiable = $event" @closed="closed">
    <p>订单列表中匹配出{{ tableList.length }}个结果，请选择您需要申请调取资料的对象</p>
    <el-table :data="tableList" border="">
      <div slot="empty">
        <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column width="55">
        <template slot-scope="scope">
          <el-checkbox @change="selectionChange(scope.row, scope.row.selection)" v-model="scope.row.selection"></el-checkbox>
        </template>
      </el-table-column>
      <el-table-column prop="id" label="订单号" width="80px"></el-table-column>
      <el-table-column prop="username" label="客户"></el-table-column>
      <el-table-column prop="assignedips" label="IP"></el-table-column>
      <el-table-column prop="create_time" label="订购时间">
        <template slot-scope="e">
          <span>{{ 0 === e.row.create_time ? "-" : $moment(1e3 * e.row.create_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
        </template>
      </el-table-column>
      <el-table-column label="订单状态">
        <template slot-scope="e">
          <span :style='"color:" + e.row.status_zh.color'>{{ e.row.status_zh.name }}</span>
        </template>
      </el-table-column>
    </el-table>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="DialogVisiable = false">取消</el-button>
      <el-button size="small" type="primary" @click="DialogVisiable = false">确定</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 2634 in js/assistApply~f71cff67.ff9f6fc6.js:1:90
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("d81d"), a("96cf"), a("1da1")),
    l = a("db75"),
    i = {
      data: function () {
        return {
          formData: {
            police: "",
            agency: "",
            ip: "",
            orderid: "",
            email: "",
            phone: "",
            police_card: "",
            law: ""
          },
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          rules: {
            police: [{
              required: !0,
              message: "请输入警官姓名",
              trigger: "blur"
            }],
            agency: [{
              required: !0,
              message: "请输入执法机构",
              trigger: "blur"
            }],
            ip: [{
              required: !0,
              message: "请输入调取IP",
              trigger: "blur"
            }],
            email: [{
              required: !0,
              message: "请输入邮件地址",
              trigger: "blur"
            }],
            phone: [{
              required: !0,
              message: "请输入联系电话",
              trigger: "blur"
            }]
          },
          fileData: {
            type: "contract"
          },
          attachmentAction: this.$baseUrl + "/agent/upload",
          DialogVisiable: !1,
          tableList: [],
          tableLoading: !1,
          alertShow: !1,
          alert: !0,
          alertText: !0,
          btnLoading: !1
        };
      },
      methods: {
        inputBlur: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (t.formData.orderid = "", t.alertText = !0, t.alertShow = !1, "" == t.formData.ip) {
                    e.next = 11;
                    break;
                  }
                  return e.next = 6, Object(l["c"])({
                    ip: t.formData.ip
                  });
                case 6:
                  a = e.sent, 200 != a.data.status && t.$message.error(a.data.msg), 0 == a.data.data.orders.length ? (t.alert = !1, t.alertShow = !0) : (t.tableList = a.data.data.orders.map(function (t) {
                    return t.selection = !1, t;
                  }), t.DialogVisiable = !0), e.next = 12;
                  break;
                case 11:
                  t.alertShow = !1;
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        closed: function () {
          this.tableList = [], "" == this.formData.orderid && (this.alert = !1, this.alertShow = !0, this.alertText = !1);
        },
        selectionChange: function (t, e) {
          var a = this;
          this.tableList = this.tableList.map(function (r) {
            return r.id == t.id ? (r.selection = e, e ? (a.formData.orderid = r.id, a.alert = !0, a.alertShow = !0) : a.formData.orderid = "") : r.selection = !1, r;
          });
        },
        reset: function () {
          this.$refs["dataForm"].resetFields(), this.formData = {
            police: "",
            agency: "",
            ip: "",
            orderid: "",
            email: "",
            phone: "",
            police_card: "",
            law: ""
          };
        },
        submit: function () {
          var t = this;
          return "" == this.formData.police_card ? this.$message.error("请上传警官证") : "" == this.formData.law ? this.$message.error("请上传法律文书") : void (this.alert && (this.btnLoading = !0, this.$refs.dataForm.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(a) {
              var r;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 8;
                      break;
                    }
                    return e.next = 3, Object(l["z"])(t.formData);
                  case 3:
                    r = e.sent, t.btnLoading = !1, 200 == r.data.status ? (t.$message.success(r.data.msg), t.$router.go(-1)) : t.$message.error(r.data.msg), e.next = 9;
                    break;
                  case 8:
                    t.btnLoading = !1;
                  case 9:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }())));
        },
        goBack: function () {
          this.$router.go(-1);
        },
        onRemove: function () {
          this.formData.police_card = "";
        },
        onRemoveTwo: function () {
          this.formData.law = "";
        },
        attachmentSuccessUpload: function (t, e, a) {
          200 == t.status ? (this.formData.police_card = t.savename, this.$refs.uploadpoliceCard.uploadFiles.length > 1 && this.$refs.uploadpoliceCard.uploadFiles.shift()) : (e.status = "error", this.$message.error(t.msg));
        },
        attachmentSuccessUploadTwo: function (t, e, a) {
          200 == t.status ? (this.formData.law = t.savename, this.$refs.uploadlaw.uploadFiles.length > 1 && this.$refs.uploadlaw.uploadFiles.shift()) : (e.status = "error", this.$message.error(t.msg));
        }
      }
    },
    s = i,
    c = (a("e782"), a("2877")),
    u = Object(c["a"])(s, r, n, !1, null, "01cc5c59", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-01cc5c59">
::v-deep .el-input,::v-deep .el-upload-list {
  width: 400px;
}
.bottomOperation,.bottomOperationAdd {
  position: fixed !important;
}
@media screen and (max-width:768px) {
  ::v-deep .el-input,::v-deep .el-upload-list {
    width: 100% !important;
  }
}
</style>
