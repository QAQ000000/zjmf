<template>
<div class="generalsup">
  <el-row :gutter="15">
    <el-form ref="generalSupportForm" :model="generalSupportFormData" :rules="generalSupportFormRules" label-width="150px">
      <el-col :span="12" :offset="6">
        <el-row :gutter="15">
          <el-col :span="12">
            <el-form-item :label="$lang.work_order_hf_list_sort" prop="ticket_reply_order">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.work_order_hf_list_sort_pla" v-model="generalSupportFormData.ticket_reply_order">
                <el-option v-for="(e, t) in ticket_reply_orderOptions" :key="t" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.kh_work_order_login" prop="nologin_send_ticket">
              <el-checkbox true-label="1" false-label="0" v-model="generalSupportFormData.nologin_send_ticket">{{ $lang.kh_work_order_login_tips }}</el-checkbox>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.product_download" prop="dl_incl_product">
              <el-checkbox true-label="1" false-label="0" v-model="generalSupportFormData.dl_incl_product">{{ $lang.product_download_tips }}</el-checkbox>
            </el-form-item>
          </el-col>
        </el-row>
      </el-col>
      <el-col :span="6" :offset="9">
        <el-form-item>
          <el-button size="small" type="primary" @click="submitForm">{{ $lang.save_submit }}</el-button>
          <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
        </el-form-item>
      </el-col>
    </el-form>
  </el-row>
</div>
</template>

<script>
// Baseline module e932 in js/Support~f71cff67.97f4bf23.js:1:3708
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    u = r("a494"),
    c = {
      data: function () {
        return {
          generalSupportFormData: {
            ticket_reply_order: void 0,
            nologin_send_ticket: "0",
            evaluate_ticket: "0",
            dl_incl_product: "0"
          },
          generalSupportFormRules: {
            ticket_reply_order: [{
              required: !0,
              message: this.$lang.work_order_hf_list_sort_pla,
              trigger: "change"
            }]
          },
          ticket_reply_orderOptions: [{
            label: this.$lang.asce,
            value: "asc"
          }, {
            label: this.$lang.desc,
            value: "desc"
          }]
        };
      },
      methods: {
        getData: async function () {
          const {data} = await Object(u["n"])();
          if (200 !== data.status) return false;
          this.generalSupportFormData = data.data.config_value;
        },
        submitForm: function () {
          this.$refs.generalSupportForm.validate(async valid => {
            if (!valid) return false;
            const {data} = await Object(u["z"])(this.generalSupportFormData);
            if (200 !== data.status) {
              this.$message({message: data.msg, type: "error"});
              return false;
            }
            this.$message({message: data.msg, type: "success"});
            this.getData();
          });
        },
        resetForm: function () {
          this.$refs.generalSupportForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    l = c,
    i = r("2877"),
    s = Object(i["a"])(l, n, a, !1, null, "2aa49380", null);
  t["default"] = s.exports;
}
</script>
