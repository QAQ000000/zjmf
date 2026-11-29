<template>
<div class="customerabstract">
  <div class="customerabstract_view">
    <el-row :gutter="20">
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <div class="customerabstract_card">
          <div class="customerabstract_title">{{ $lang.customer_information }}</div>
          <div class="customerabstract_lis">
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.name }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ summary.username }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.firm }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ summary.companyname }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.nation }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ summary.country }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.province }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ summary.province }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.city }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ summary.city }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.address }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ summary.address1 }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.tel_phone3 }}</div>
              </el-col>
              <el-col v-if="summary.phonenumber" :span="16">
                <div>&#32;{{ summary.phonenumber }}&#32;<el-tooltip effect="light" :content="$lang.is_bind" placement="right"><i class="el-icon-circle-check" style="color: green; cursor: pointer; font-weight: 600"></i></el-tooltip></div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.email }}</div>
              </el-col>
              <el-col v-if="summary.email" :span="16">
                <div>&#32;{{ summary.email }}&#32;<el-tooltip effect="light" :content="$lang.is_bind" placement="right"><i class="el-icon-circle-check binded"></i></el-tooltip></div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">QQ</el-col>
              <el-col :span="16">{{ summary.qq }}</el-col>
            </el-row>
            <el-row>
              <el-col :span="8">{{ $lang.sale }}</el-col>
              <el-col :span="16">{{ summary.saler }}</el-col>
            </el-row>
          </div>
          <div class="customerabstract_btns">
            <el-row>
              <el-col :span="24">
                <i class="el-icon-s-custom"></i>
                <a class="customer-login" :href="summary.home_url" target="_blank" @mousedown="toShopping">{{ $lang.log_customer }}</a>
              </el-col>
            </el-row>
          </div>
        </div>
      </el-col>
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <div class="customerabstract_card">
          <div class="customerabstract_title">{{ $lang.finances_Bill }}</div>
          <div class="customerabstract_lis">
            <el-row v-for="(e, a, r) in invoices" :key="r">
              <el-col :span="6">
                <div :style="{   color: e.status_zh.color }">{{ e.status_zh.name }}</div>
              </el-col>
              <el-col :span="18">
                <div>{{ e.num }}({{ e.total }})</div>
              </el-col>
            </el-row>
            <div style="margin: 10px 0; font-weight: 700">{{ $lang.income }}</div>
            <el-row>
              <el-col :span="6">
                <div>{{ $lang.total_income }}</div>
              </el-col>
              <el-col :span="18">
                <div>{{ intotal }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="6">
                <div>{{ $lang.total_spend }}</div>
              </el-col>
              <el-col :span="18">
                <div>{{ outtotal }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="6">
                <div>{{ $lang.income }}</div>
              </el-col>
              <el-col :span="18">
                <div>{{ income }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="6">
                <div>{{ $lang.remain_sum }}</div>
              </el-col>
              <el-col :span="18">
                <div>{{ credit }}</div>
              </el-col>
            </el-row>
          </div>
          <div class="customerabstract_btns">
            <el-row>
              <el-col :span="24">
                <el-link icon="el-icon-tickets" @click="addBillHandleClick">{{ $lang.add_bill }}</el-link>
              </el-col>
              <el-col :span="24">
                <el-link icon="el-icon-document" @click="dialogVisible = true">{{ $lang.create_bill }}</el-link>
              </el-col>
              <el-col :span="24">
                <el-link icon="el-icon-coin" @click="toBalance">{{ $lang.balance_manage }}</el-link>
              </el-col>
            </el-row>
          </div>
        </div>
      </el-col>
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <div class="customerabstract_card">
          <div class="customerabstract_title">{{ $lang.product_service }}</div>
          <div class="customerabstract_lis">
            <el-row v-for="(e, a, r) in host_server" :key="r">
              <el-col :span="8">
                <div>{{ e.type_zh }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ e.active }}({{ e.total }})</div>
              </el-col>
            </el-row>
          </div>
        </div>
        <div class="customerabstract_card">
          <div class="customerabstract_title">{{ $lang.other_info }}</div>
          <div class="customerabstract_lis">
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.state }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.status }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.user_group }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.groupname }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.create_time }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.create_time ? $moment(1e3 * other_info.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.register_time }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.register_time }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.last_login_time }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.last_login ? $moment(1e3 * other_info.last_login).format("YYYY-MM-DD HH:mm") : "-" }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.last_Login_ip }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.last_login_ip }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.last_login_host }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ other_info.host }}</div>
              </el-col>
            </el-row>
          </div>
        </div>
      </el-col>
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <div class="customerabstract_card">
          <div class="customerabstract_title">{{ $lang.other_operate }}</div>
          <div class="customerabstract_btns">
            <el-row>
              <el-col :span="24">
                <el-link icon="el-icon-circle-close" @click="closeCustomer">{{ $lang.close_customer_account }}</el-link>
              </el-col>
              <el-col :span="24">
                <el-link icon="el-icon-delete" @click="deleteCustomer">{{ $lang.delete_customer_account }}</el-link>
              </el-col>
              <el-col :span="24">
                <router-link :to='{   path: "/add-order",   query: {     uid: id   } }'>
                  <el-link icon="el-icon-circle-plus-outline">{{ $lang.add_new_order }}</el-link>
                </router-link>
              </el-col>
            </el-row>
          </div>
        </div>
        <div v-if="hasCertificationInfo" class="customerabstract_card">
          <div class="customerabstract_title">{{ $lang.realname_info }}</div>
          <div class="customerabstract_lis">
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.realname_type }}</div>
              </el-col>
              <el-col v-if="0 === certificationInfo.status" :span="10">{{ $lang.unverified }}</el-col>
              <el-col v-if="0 !== certificationInfo.status" :span="10">
                <div>&#32;{{ 1 === certificationInfo.type ? "" + $lang.personal : "" + $lang.enterprise }} / {{ _f("statusFilter")(certificationInfo.status) }}&#32;</div>
              </el-col>
              <el-col v-if="1 === certificationInfo.status || 2 === certificationInfo.status" class="tar" :span="6">
                <span class="change_status" @click="changeStatus">{{ $lang.change_state }}</span>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.realname_time }}</div>
              </el-col>
              <el-col :span="16">&#32;{{ certificationInfo.create_time ? $moment(1e3 * certificationInfo.create_time).format("YYYY-MM-DDHH:mm") : "-" }}&#32;</el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.name }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ certificationInfo.name ? certificationInfo.name : "-" }}</div>
              </el-col>
            </el-row>
            <el-row>
              <el-col :span="8">
                <div>{{ $lang.id_number }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ certificationInfo.idcard ? certificationInfo.idcard : "-" }}</div>
              </el-col>
            </el-row>
            <el-row v-if="2 === certificationInfo.type">
              <el-col :span="8">
                <div>{{ $lang.enterprise_number }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ certificationInfo.company_organ_code ? certificationInfo.company_organ_code : "-" }}</div>
              </el-col>
            </el-row>
            <el-row v-if="2 === certificationInfo.type">
              <el-col :span="8">
                <div>{{ $lang.enterprise }}</div>
              </el-col>
              <el-col :span="16">
                <div>{{ certificationInfo.company_name ? certificationInfo.company_name : "-" }}</div>
              </el-col>
            </el-row>
          </div>
        </div>
      </el-col>
    </el-row>
  </div>
  <div class="customerabstract_hosts">
    <div class="customerabstract_table_title">{{ $lang.product_service }}</div>
    <el-table style="width: 100%" :data="hosts" border="">
      <el-table-column label="ID" width="80">
        <template slot-scope="{ row: a }">
          <router-link :to='{   name: "productInnerpage",   query: {     id: id,     hid: a.hid   } }'>
            <el-link @click="goToProduct(a.hid)">{{ a.hid }}</el-link>
          </router-link>
        </template>
      </el-table-column>
      <el-table-column prop="hostname" :label="$lang.product_service" min-width="200">
        <template slot-scope="{ row: a }">
          <router-link :to='{   name: "productInnerpage",   query: {     id: id,     hid: a.hid   } }'>
            <el-link :style="{   color: a.status_color }" @click="goToProduct(a.hid)">{{ a.hostname }}</el-link>
          </router-link>
        </template>
      </el-table-column>
      <el-table-column prop="amount" :label="$lang.sum" min-width="100"></el-table-column>
      <el-table-column :label="$lang.payment_period" width="80">
        <template slot-scope="{ row: n }">&#32;{{ n.billingcycle }}&#32;</template>
      </el-table-column>
      <el-table-column :label="$lang.order_time" min-width="120">
        <template slot-scope="{ row: n }">&#32;{{ n.regdate ? $moment(1e3 * n.regdate).format("YYYY-MM-DD") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column :label="$lang.due_time" min-width="120">
        <template slot-scope="{ row: n }">&#32;{{ n.nextduedate ? $moment(1e3 * n.nextduedate).format("YYYY-MM-DD") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="domainstatus" :label="$lang.state" width="100">
        <template slot-scope="{ row: a }">
          <el-tag :style='{   "background-color": a.status_color,   color: "#ffff",   "border-color": a.status_color }' size="small" type="info">&#32;{{ a.domainstatus }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operate" width="100">
        <template slot-scope="{ row: a }">
          <el-button size="small" type="primary" icon="el-icon-edit" @click="goToProduct(a.hid)">{{ $lang.edit }}</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-dialog :title="$lang.create_bill" :visible="dialogVisible" width="30%" @update:visible="dialogVisible = $event">
    <div>{{ $lang.charge_account }}</div>
    <div class="mt-20 tac">&#32;{{ $lang.sum }}: <el-input-number size="small" :controls="false" :precision="2" v-model="rechargeAmount"></el-input-number></div>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" @click="creatBillHandleClick">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 114e in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:189
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (n("a9e3"), n("96cf"), n("1da1")),
    o = n("f6b0"),
    i = n("78e3"),
    c = n("7ded"),
    l = {
      data: function () {
        return {
          id: this.$route.query.id,
          summary: {},
          invoices: {},
          intotal: "",
          outtotal: "",
          income: "",
          credit: "",
          host_server: {},
          other_info: {},
          hosts: [],
          certificationInfo: {},
          hasCertificationInfo: !1,
          dialogVisible: !1,
          rechargeAmount: 0
        };
      },
      filters: {
        statusFilter: function (t) {
          switch (t) {
            case 1:
              return "已认证";
            case 2:
              return "未通过";
            case 3:
              return "待审核";
            case 4:
              return "已提交资料";
          }
        }
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["t"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 404 === a.status && (t.$message.error(a.msg), t.$router.push("/customer-list")), 200 === a.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  for (r in t.summary = a.summary, a.invoices) "draft" !== r && "overdue" !== r && "collections" !== r && (t.invoices[r] = a.invoices[r]);
                  t.intotal = a.intotal, t.outtotal = a.outtotal, t.income = a.income, t.credit = a.credit, t.host_server = a.host_server, t.other_info = a.other_info, t.hosts = a.hosts ? a.hosts.reverse() : a.hosts, t.$store.dispatch("addcustomerInfo", a.summary);
                case 17:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toShopping: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["w"])(t.id);
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : localStorage.setItem("OrfLcI2IqQItv0vS", a.jwt);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        setToken: function () {},
        getCommon: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(c["b"])();
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : localStorage.setItem("common", JSON.stringify(a.data));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        personDetail: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["z"])(t.$route.query.id);
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? (t.$message.error(a.msg), t.hasCertificationInfo = !1) : (t.certificationInfo = a.certifi_message, t.hasCertificationInfo = !0);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addBillHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["c"])({
                    uid: t.id
                  });
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.$message.success(a.msg), setTimeout(function () {
                    t.$router.push({
                      path: "/bill-detail",
                      query: {
                        id: a.invoice_id,
                        uid: t.id
                      }
                    });
                  }, 500));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        creatBillHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["b"])({
                    uid: Number(t.id),
                    amount: t.rechargeAmount
                  });
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.$message.success(a.msg), t.dialogVisible = !1, t.$router.push({
                    path: "/customer-view/bill",
                    query: {
                      id: t.id
                    }
                  }));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toBalance: function () {
          var t = this.$baseUrl + "/#/balance-details1?id=" + this.id;
          window.open(t, "balance", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=yes, status=no");
        },
        goToProduct: function (t) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: this.id,
              hid: t
            }
          });
        },
        closeCustomer: function () {
          var t = this;
          this.$confirm(this.$lang.close_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["h"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.close_success
                  });
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: "".concat(t.$lang.cancel_operation)
            });
          });
        },
        deleteCustomer: function () {
          var t = this;
          this.$confirm(this.$lang.delete_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["m"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.delete_success
                  }), t.$router.push({
                    name: "customerList"
                  });
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: t.$lang.cancel_operation
            });
          });
        },
        changeStatus: function () {
          var t = this,
            e = 2 === this.certificationInfo.status ? this.$lang.certified : this.$lang.not_pass;
          this.$confirm(e, this.$lang.update_realname_state, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["e"])({
              uid: t.id,
              type: t.certificationInfo.type,
              status: 2 === t.certificationInfo.status ? 1 : 2
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.personDetail());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData(), this.personDetail();
      }
    },
    u = l,
    _ = (n("06e7"), n("2877")),
    d = Object(_["a"])(u, a, r, !1, null, "2cf09ed4", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-2cf09ed4">
.customerabstract_view .customerabstract_card {
  background-color: #f4f4f4;
  border-radius: 5px;
  padding: 5px 5px 10px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  margin-bottom: 20px;
  font-size: 12px;
}
.customerabstract_view .customerabstract_title {
  text-align: center;
  margin-bottom: 10px;
  font-weight: 700;
  color: #333;
}
.customerabstract_view .customerabstract_lis {
  background-color: #fff;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 0 5px 5px;
  margin-bottom: 10px;
}
.customerabstract_view .customerabstract_lis .el-row {
  padding: 5px 0;
}
.customerabstract_view .customerabstract_lis .el-row:nth-of-type(2n) {
  background-color: #f4f4f4;
}
.customerabstract_view .customerabstract_lis .el-tag {
  margin-left: 5px;
}
.customerabstract_view .customerabstract_btns {
  margin-left: 10px;
}
.customerabstract_view .customerabstract_btns .el-col {
  height: 25px;
  line-height: 25px;
  margin-bottom: 5px;
}
.customerabstract_hosts .customerabstract_table_title {
  height: 30px;
  line-height: 30px;
  text-align: center;
  font-size: 14px;
  background-color: #f4f4f4;
}
.change_status {
  border-radius: 2px;
  padding: 0 10px;
  color: #fff;
  background-color: #409eff;
  border-color: #409eff;
  cursor: pointer;
}
.change_status:hover {
  background: #66b1ff;
  border-color: #66b1ff;
  color: #fff;
}
.customer-login {
  color: #333;
}
.customer-login:hover {
  color: #409eff;
  text-decoration: underline;
}
</style>
