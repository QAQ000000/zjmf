<template>
<div>
  <h5 class="mt-0">&#32;{{ $lang.agent_hint }}&#32;<el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=136&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></h5>
  <el-button size="small" type="success" @click="toAdd">{{ $lang.add_supplier }}</el-button>
  <el-table class="mt-10 datatable" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="name" :label="$lang.name_designation">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "configure-edit",   query: {     id: r.id,     name: r.name,     type: r.type   } }'>
          <el-link @click="goToView(r)">{{ r.name }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="type_zh" :label="$lang.type"></el-table-column>
    <el-table-column prop="hostname" :label="$lang.address_of_the_interface"></el-table-column>
    <el-table-column prop="product_num" :label="$lang.sold_set_up_goods" width="180">
      <template slot="header">
        <span class="mr-5">{{ $lang.sold_set_up_goods }}</span>
        <el-popover placement="top-start" title="" width="200" trigger="hover">
          <el-row>
            <el-col :span="24">{{ $lang.sold }}</el-col>
            <el-col :span="24">{{ $lang.have_set_quantity_of_commodity }}</el-col>
          </el-row>
          <i class="el-icon-question blue_qus" slot="reference"></i>
        </el-popover>
      </template>
      <template slot-scope="{ row: r }"><span>{{ r.product_num }}</span>/ <span>{{ r.set_product_num }}</span></template>
    </el-table-column>
    <el-table-column prop="active_host_num" :label="$lang.product_quantity" width="160">
      <template slot="header">
        <span class="mr-5">{{ $lang.product_quantity }}</span>
        <el-popover placement="top-start" title="" width="200" trigger="hover">
          <el-row>
            <el-col :span="24">{{ $lang.normal_quantity }}</el-col>
            <el-col :span="24">{{ $lang.total_quantity }}</el-col>
          </el-row>
          <i class="el-icon-question blue_qus" slot="reference"></i>
        </el-popover>
      </template>
      <template slot-scope="{ row: r }"><span>{{ r.active_host_num }}</span>/ <span>{{ r.host_num }}</span></template>
    </el-table-column>
    <el-table-column prop="status" :label="$lang.state" width="120" sortable="" align="center">
      <template slot="header">
        <span class="mr-5">{{ $lang.state }}</span>
        <el-popover placement="top-start" title="" width="200" trigger="hover">
          <el-row>
            <el-col :span="24">{{ $lang.click_here_to_refresh }}</el-col>
          </el-row>
          <i class="el-icon-question blue_qus" slot="reference"></i>
        </el-popover>
      </template>
      <template slot="header">
        <i class="el-icon-refresh mr-5" style="cursor: pointer" @click="function (e) {   return (e.stopPropagation(), getAllStatus(e)); }"></i>
      </template>
      <template slot-scope="{ row: r }">
        <template v-if='"manual" != r.type'>
          <el-tooltip v-if="!(r.loading || 1 !== r.status)" effect="dark" :content="r.desc" placement="right">
            <i class="el-icon-circle-check yes-icon" @click="refreashStatus(r)"></i>
          </el-tooltip>
          <el-tooltip v-if="!(r.loading || 0 !== r.status)" effect="dark" :content="r.desc" placement="right">
            <i class="el-icon-circle-close no-icon" style="color: #fff; background-color: red" @click="refreashStatus(r)"></i>
          </el-tooltip>
          <i v-if="r.loading" class="el-icon-loading"></i>
        </template>
      </template>
    </el-table-column>
    <el-table-column prop="credit" :label="$lang.remain_sum" align="center">
      <template slot-scope="{ row: r }">
        <i v-if="r.loadingTwo" class="el-icon-loading"></i>
        <span v-else :style='r.credit &lt; 100 &amp;&amp; "" != r.credit ? "color:red;" : ""'>&#32;{{ r.prefix || "" }}{{ r.credit || "-" }}&#32;</span>
      </template>
    </el-table-column>
    <el-table-column prop="des" :label="$lang.describe">
      <template slot-scope="{ row: a }">&#32;{{ a.des || "-" }}&#32;</template>
    </el-table-column>
    <el-table-column :label="$lang.management" width="120" align="center">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="toEdit(e.row)">{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteHandleClick(e.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog :visible="dialogVisiable" :title='formData.id ? "编辑上游" : "添加上游"' width="500px" @update:visible="dialogVisiable = $event" @close="dialogClose">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="auto">
      <el-form-item label="接口类型">
        <el-select style="width: 100%" :disabled="0 != formData.id" placeholder="选择排序" size="small" @change="changeType" v-model="formData.type">
          <el-option value="manual" label="手动"></el-option>
          <el-option value="zjmf_api" label="智简魔方"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="名称" prop="name">
        <span slot="label"> 名称 <el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">自定义，建议填写上游的公司名称，便于查看</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input size="small" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item v-if='"manual" == formData.type' label="联系方式" prop="contact_way">
        <el-input size="small" v-model="formData.contact_way"></el-input>
      </el-form-item>
      <el-form-item v-if='"zjmf_api" == formData.type' label="接口地址(IP或者域名)" prop="hostname">
        <span slot="label"> 接口地址(IP或者域名) <el-popover placement="top-start" title="" width="230" trigger="hover"><el-row><el-col :span="24">上游魔方财务系统的访问地址或ip</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input size="small" v-model="formData.hostname"></el-input>
      </el-form-item>
      <el-form-item v-if='"zjmf_api" == formData.type' label="用户名" prop="username">
        <span slot="label"> 用户名 <el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">您在上游注册的账号，手机/邮箱</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input size="small" v-model="formData.username"></el-input>
      </el-form-item>
      <el-form-item v-if='"zjmf_api" == formData.type' label="API密钥" prop="password">
        <span slot="label"> API密钥 <el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">您在上游获取的api密钥，【上游客户中心-安全中心-API】点击【查看密钥】</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input size="small" show-password="" v-model="formData.password"></el-input>
      </el-form-item>
      <el-form-item label="描述" prop="des">
        <el-input size="small" v-model="formData.des"></el-input>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button size="small" @click="dialogVisiable = false">取消</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submit">确定</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 1c84 in js/ZjmfApi~31ecd969.a1bf15c6.js:1:648
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("4de4"), a("4160"), a("b0c0"), a("a9e3"), a("ac1f"), a("3ca3"), a("841c"), a("159b"), a("ddb0"), a("b85c"), a("e52a")),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.up_management
      },
      data: function () {
        return {
          tableLoading: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sort: "desc"
          },
          tableData: [],
          total: 0,
          dialogVisiable: !1,
          formData: {
            id: 0,
            name: "",
            hostname: "",
            username: "",
            password: "",
            des: "",
            type: "manual",
            contact_way: ""
          },
          rules: {
            name: [{
              required: !0,
              message: "请输入名称",
              trigger: "blur"
            }],
            hostname: [{
              required: !0,
              message: "请输入接口地址",
              trigger: "blur"
            }],
            username: [{
              required: !0,
              message: "请输入用户名",
              trigger: "blur"
            }],
            password: [{
              required: !0,
              message: "请输入密码",
              trigger: "blur"
            }],
            contact_way: [{
              required: !0,
              message: "请输入联系方式",
              trigger: "blur"
            }]
          },
          btnLoading: !1
        };
      },
      methods: {
        changeType: function () {
          this.formData.hostname = "", this.formData.username = "", this.formData.password = "", this.formData.contact_way = "", this.$refs.elForm.clearValidate();
        },
        goToView: function (t) {
          this.$router.push({
            path: "configure-edit",
            query: {
              id: t.id,
              name: t.name,
              type: t.type
            }
          });
        },
        async getData() {
          this.tableLoading = true;
          const { data } = await Object(i["d"])(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            (data.data.list || []).forEach(async row => {
              row.desc = row.status ? "链接成功" : "链接失败";
              row.loading = false;
              row.loadingTwo = true;
              row.credit = "";
              row.prefix = "";
            });
            this.tableData = data.data.list;
            for (const row of this.tableData) {
              await Object(i["g"])({ id: row.id }).then(({ data }) => {
                row.loadingTwo = false;
                if (data.status == 200) {
                  row.credit = Number(data.data.credit);
                  row.prefix = data.data.currency.prefix;
                }
              });
            }
            // Route-triggered refresh checks only the first supplier.
            for (const row of this.tableData) {
              if (row.id == this.$route.params.refreshId) this.refreashStatus(row);
              break;
            }
            this.total = data.data.sum;
          }
          this.tableLoading = false;
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (t, e, a) {
          this.search.orderby = t.prop, "ascending" === t.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        toAdd: function () {
          this.$router.push({
            path: "add-supplier"
          });
        },
        toEdit: function (t) {
          this.$router.push({
            path: "add-supplier",
            query: {
              id: t.id
            }
          });
        },
        async getApiDetail(id) {
          const { data } = await Object(i["c"])(id);
          if (data.status !== 200) this.$message.error(data.msg);
        },
        dialogClose: function () {
          this.$refs.elForm.resetFields();
        },
        submit() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            const editing = Boolean(this.formData.id);
            this.btnLoading = true;
            const save = editing ? i["f"] : i["a"];
            const { data } = await save(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.dialogVisiable = false;
              await this.getData();
              const row = editing
                ? this.tableData.filter(row => row.id === this.formData.id)[0]
                : this.tableData[0];
              this.refreashStatus(row);
            }
            this.btnLoading = false;
          });
        },
        deleteHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_api, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["b"])(t.id).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.getData());
            });
          }).catch(function () {});
        },
        async refreashStatus(row) {
          row.loading = true;
          const { data } = await Object(i["e"])(row.id);
          if (data.status !== 200) {
            this.$message.error(data.msg || "刷新失败");
          } else {
            row.desc = data.data.desc || "刷新失败";
            row.status = data.data.status;
          }
          row.loading = false;
        },
        getAllStatus: function () {
          var t = this;
          (this.tableData || []).forEach(function (e) {
            t.refreashStatus(e);
          });
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = l,
    u = (a("58e9"), a("2877")),
    d = Object(u["a"])(c, r, n, !1, null, "f94ad29c", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-f94ad29c">
.datatable::v-deep .el-input.is-disabled .el-input__inner {
  background-color: #fff;
  border-color: #fff;
  color: #333;
  padding: 0;
  height: 20px;
  line-height: 20px;
  cursor: auto;
}
::v-deep .el-table th>.cell {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
</style>
