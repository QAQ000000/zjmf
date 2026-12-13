<template>
<div>
  <h2>{{ groupId ? $lang.edit : $lang.establish }}{{ $lang.global_configuration }}</h2>
  <el-divider></el-divider>
  <el-row>
    <el-col class="from-box" :xs="24" :sm="16" :md="11" :lg="10" :xl="9">
      <el-form ref="elForm" :model="groupFormData" :rules="groupRules" label-width="100px">
        <el-row>
          <el-form-item :label="$lang.group_name1" prop="name">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.group_name1_pla" clearable="" v-model="groupFormData.name"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.describe" prop="description">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="groupFormData.description"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.designated_products" prop="p_id">
            <el-select :style='{   width: "100%" }' size="small" collapse-tags="" :placeholder="$lang.designated_products_pla" multiple="" filterable="" clearable="" @change="$forceUpdate()" v-model="groupFormData.p_id">
              <el-option-group v-for="e in groupList" :key='"group" + e.id' :label="e.name">
                <el-option v-for="(t, e) in e.product" :key='"pro" + e' :label='t.name + "-" + t.type' :value="t.id"></el-option>
              </el-option-group>
            </el-select>
          </el-form-item>
        </el-row>
      </el-form>
    </el-col>
  </el-row>
  <el-row v-if="groupId">
    <el-col class="tac" :span="24">
      <el-button size="small" @click="addOptionHandleClick">{{ $lang.add_configuration_item }}</el-button>
    </el-col>
  </el-row>
  <el-row v-if="groupId">
    <el-col :span="24">
      <el-table class="mt-10" style="width: 100%" :data="optionTableData" :default-sort='{   prop: "order" }'>
        <el-table-column prop="id" label="ID" sortable="" width="80"></el-table-column>
        <el-table-column prop="gid" :label='$lang.group + "ID"' sortable=""></el-table-column>
        <el-table-column prop="option_name" :label="$lang.configuration_item_name" sortable=""></el-table-column>
        <el-table-column prop="option_type" :label="$lang.configuration_item_type" sortable="">
          <template slot-scope="e">
            <span>{{ _f("typeFilter")(e.row.option_type) }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="order" :label="$lang.sort" sortable="">
          <template slot-scope="scope">
            <el-input :style='{   width: "50%" }' size="small" v-model="scope.row.order"></el-input>
          </template>
        </el-table-column>
        <el-table-column prop="hidden" :label="$lang.whether_to_hide" sortable="">
          <template slot-scope="scope">
            <el-checkbox :true-label="1" :false-label="0" v-model="scope.row.hidden"></el-checkbox>
          </template>
        </el-table-column>
        <el-table-column prop="upgrade" :label="$lang.upgrade_and_downgrade_allowed" sortable="">
          <template slot-scope="scope">
            <el-checkbox :true-label="1" :false-label="0" v-model="scope.row.upgrade"></el-checkbox>
          </template>
        </el-table-column>
        <el-table-column prop="is_discount" :label="$lang.application_discount_code" sortable="">
          <template slot-scope="scope">
            <el-checkbox :true-label="1" :false-label="0" v-model="scope.row.is_discount"></el-checkbox>
          </template>
        </el-table-column>
        <el-table-column prop="title" :label="$lang.operation" width="135" align="center">
          <template slot-scope="e">
            <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editOptionHanleClick(e.row.id)">{{ $lang.edit }}</el-button>
            <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteOptionHandleClick(e.row.id)">{{ $lang.delete }}</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-row class="mt-10">
    <el-col class="tac" :span="24">
      <el-button size="small" type="primary" :loading="btnLoading" @click="saveChangesSubmitForm">&#32;{{ groupId ? $lang.save_the_changes : $lang.confirm_creation }}&#32;</el-button>
      <el-button size="small" @click="backtToGroupListHandleClick">{{ $lang.get_back }}</el-button>
      <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module c0e4 in js/EditConfigurableOptionGroup~31ecd969.d35925c0.js:1:4204
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r,
    o = __adminRender0,
    a = __adminStaticRenderFns0,
    u = (n("a4d3"), n("e01a"), n("4160"), n("caad"), n("b0c0"), n("ac1f"), n("2532"), n("5319"), n("159b"), n("33e2")),
    s = n("6a8e"),
    l = {
      inject: ["reload"],
      metaInfo: function () {
        return {
          title: this.groupId ? window.zjmf_cw_lang.edit_global_configuration : window.zjmf_cw_lang.creation_global_configuration
        };
      },
      data: function () {
        return {
          prePage: this.$route.query.prePage,
          groupId: this.$route.query.groupId,
          groupList: [],
          groupFormData: {
            name: void 0,
            description: void 0,
            p_id: [],
            global: 1
          },
          groupRules: {
            name: [{
              required: !0,
              message: this.$lang.group_name1_pla,
              trigger: "blur"
            }],
            description: [{
              required: !0,
              message: this.$lang.enter_describe,
              trigger: "blur"
            }],
            p_id: []
          },
          optionTableData: [],
          preWindow: null,
          btnLoading: !1
        };
      },
      beforeCreate: function () {
        r = this;
      },
      filters: {
        typeFilter: function (t) {
          switch (t) {
            case 1:
              return r.$lang.drop_down;
            case 2:
              return r.$lang.single_choice;
            case 3:
              return r.$lang.yes_or_no;
            case 4:
              return r.$lang.amount;
            case 5:
              return r.$lang.operate_system;
            case 6:
              return r.$lang.cpu_core_radio;
            case 7:
              return r.$lang.cpu_core_range;
            case 8:
              return r.$lang.memory_radio;
            case 9:
              return r.$lang.memory_range;
            case 10:
              return r.$lang.bandwidth_radio;
            case 11:
              return r.$lang.bandwidth_range;
            case 12:
              return r.$lang.data_center;
            case 13:
              return r.$lang.single_chioce_system_disk_capacity;
            case 14:
              return r.$lang.single_chioce_system_disk_capacity_range;
          }
        }
      },
      methods: {
        async getProductList() {
          const { data } = await Object(s["f"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.groupList = data.client_groups;
          if (this.groupId) this.getEditGroupsPage();
        },
        async getEditGroupsPage() {
          const { data } = await Object(u["l"])(this.groupId, 1);
          if (data.status !== 200) return;

          const productIds = [];
          (this.groupList || []).forEach(group => {
            (group.product || []).forEach(product => productIds.push(product.id));
          });
          this.groupFormData = data.group;
          this.groupFormData.p_id = [];
          (data.pid || []).forEach(link => {
            if (productIds.includes(link.pid)) this.groupFormData.p_id.push(link.pid);
          });
          this.optionTableData = data.options;
        },
        saveChangesSubmitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return;

            if (!this.groupId) {
              this.btnLoading = true;
              const { data } = await Object(u["c"])(this.groupFormData);
              if (data.status === 200) {
                this.$message.success(data.msg);
                this.groupId = data.groupid;
                this.$router.replace({
                  path: "/edit-configurable-option-group",
                  query: { groupId: data.groupid, prePage: this.prePage }
                });
                this.getEditGroupsPage();
              } else {
                this.$message.error(data.msg);
              }
              this.btnLoading = false;
              return;
            }

            const order = [], hidden = [], upgrade = [], is_discount = [];
            (this.optionTableData || []).forEach(option => {
              order[option.id] = option.order;
              hidden[option.id] = option.hidden;
              upgrade[option.id] = option.upgrade;
              is_discount[option.id] = option.is_discount;
            });
            const payload = {
              gid: this.groupFormData.id,
              name: this.groupFormData.name,
              description: this.groupFormData.description,
              productlinks: this.groupFormData.p_id,
              order,
              hidden,
              upgrade,
              is_discount,
              global: this.groupFormData.global,
              upstream_id: this.groupFormData.upstream_id
            };
            this.btnLoading = true;
            const { data } = await Object(u["k"])(this.$qs.stringify(payload));
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getEditGroupsPage();
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        backtToGroupListHandleClick: function () {
          this.$router.push({
            path: "/configurable-option",
            query: {
              type: this.prePage
            }
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        addOptionHandleClick: function () {
          var t = this,
            e = this.$baseUrl + "/#/edit-configurable-option1?groupId=" + this.groupId;
          this.preWindow = window.open(e, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var n = setInterval(function () {
            t.preWindow.closed && (clearInterval(n), t.reload());
          }, 500);
        },
        editOptionHanleClick: function (t) {
          var e = this,
            n = this.$baseUrl + "/#/edit-configurable-option1?groupId=" + this.groupId + "&optionId=" + t;
          this.preWindow && this.preWindow.close(), this.preWindow = window.open(n, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var r = setInterval(function () {
            e.preWindow.closed && (clearInterval(r), e.reload());
          }, 500);
        },
        deleteOptionHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(u["e"])(t).then(function (t) {
              200 === t.data.status ? (e.$message.success(t.data.msg), e.getEditGroupsPage()) : e.$message.warning(t.data.msg);
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getProductList();
      }
    },
    c = l,
    d = (n("0395"), n("2877")),
    p = Object(d["a"])(c, o, a, !1, null, "1796f07e", null);
  e["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-1796f07e">
.from-box {
  margin: 0 31.3%;
}
@media screen and (min-width:767px) and (max-width:992px) {
  .from-box {
    margin: 0 13%;
  }
}
@media screen and (max-width:767px) {
  .from-box {
    margin: 0;
  }
}
</style>
