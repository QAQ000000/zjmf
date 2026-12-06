<template>
<div class="saaist-check-detail">
  <div style="max-height: 75vh; overflow-x: hidden">
    <div class="back">
      <i class="back-icon el-icon-arrow-left" @click="back"></i>
      <span class="back-title">协查详情</span>
    </div>
  </div>
  <div class="deliver-title"> 协查申请信息 </div>
  <div>
    <el-row class="mb-10">
      <el-col :span="8" :xs="24">
        <span class="cus-label">警官姓名：</span>
        <span class="cus-value">{{ inspection.police }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">执法机构：</span>
        <span class="cus-value">{{ inspection.agency }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">调取IP：</span>
        <span class="cus-value">{{ inspection.ip }}</span>
      </el-col>
    </el-row>
    <el-row class="mb-20">
      <el-col :span="8" :xs="24">
        <span class="cus-label">邮件地址：</span>
        <span class="cus-value">{{ inspection.email }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">联系手机：</span>
        <span class="cus-value">{{ inspection.phone }}</span>
      </el-col>
    </el-row>
    <el-row>
      <el-col class="flex" :span="8" :xs="24">
        <span class="cus-label">警官证：</span>
        <img class="cus-img mr-10" :src="inspection.police_card">
      </el-col>
      <el-col class="flex" :span="8" :xs="24">
        <span class="cus-label">法律文书：</span>
        <img class="cus-img mr-10" :src="inspection.law">
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">备注：</span>
        <span class="cus-value">XXXXXXXXXX</span>
      </el-col>
    </el-row>
  </div>
  <div class="deliver-title"> IP购买人信息 </div>
  <div>
    <div class="mb-20">基础信息</div>
    <el-row class="mb-10">
      <el-col :span="8" :xs="24">
        <span class="cus-label">用户名：</span>
        <span class="cus-value">{{ client.username }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">创建时间：</span>
        <span class="cus-value">{{ $moment(1e3 * client.create_time).format("YYYY-MM-DD hh:mm:ss") }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">注册时长：</span>
        <span class="cus-value">{{ client.register }}天</span>
      </el-col>
    </el-row>
    <el-row class="mb-20">
      <el-col :span="8" :xs="24">
        <span class="cus-label">最后登录时间：</span>
        <span class="cus-value">{{ $moment(1e3 * client.lastlogin).format("YYYY-MM-DD hh:mm:ss") }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">最后登录IP：</span>
        <span class="cus-value">{{ client.lastloginip }}</span>
      </el-col>
    </el-row>
    <div class="mb-20">认证信息</div>
    <el-row class="mb-10">
      <el-col :span="8" :xs="24">
        <span class="cus-label">姓名：</span>
        <span class="cus-value">{{ agent.name }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">邮箱：</span>
        <span class="cus-value">{{ agent.email }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">联系电话：</span>
        <span class="cus-value">{{ agent.phone }}</span>
      </el-col>
    </el-row>
    <el-row class="mb-10">
      <el-col :span="8" :xs="24">
        <span class="cus-label">联系地址：</span>
        <span class="cus-value">{{ agent.address }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">公司名称：</span>
        <span class="cus-value">{{ agent.company }}</span>
      </el-col>
      <el-col :span="8" :xs="24">
        <span class="cus-label">公司地址：</span>
        <span class="cus-value">{{ agent.company_address }}</span>
      </el-col>
    </el-row>
    <el-row class="mb-20">
      <el-col class="flex" :span="8" :xs="24">
        <span class="cus-label">身份证：</span>
        <img v-if="agent.img_one" class="cus-img mr-10" :src="agent.img_one">
        <img v-if="agent.img_two" class="cus-img mr-10" :src="agent.img_two">
      </el-col>
      <el-col class="flex" :span="8" :xs="24">
        <span class="cus-label">营业执照：</span>
        <template v-if="agent.business_license &amp;&amp; agent.business_license.length &gt; 0">
          <img v-for="(t, a) in agent.business_license" :key="a" class="cus-img mr-10" :src="t">
        </template>
      </el-col>
    </el-row>
    <div class="mb-20">购买信息</div>
    <el-table class="mb-20" :data="order">
      <el-table-column prop="id" label="订单号" width="180" align="center"></el-table-column>
      <el-table-column prop="buy" label="产品" width="200">
        <template slot-scope="{ row: e }">
          <div>
            <el-link>{{ e.name }}</el-link>
          </div>
          <div class="primary-color">{{ e.domain }}</div>
        </template>
      </el-table-column>
      <el-table-column prop="type_zh" label="产品类型" align="center"></el-table-column>
      <el-table-column prop="dedicatedip" label="IP" align="center"></el-table-column>
      <el-table-column label="订单状态/退款进度" align="center" width="200">
        <template slot-scope="{ row: e }">
          <div :style="{   color: e.status_zh.color }">&#32;{{ e.status_zh.name }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="create_time" label="订购时间" align="center">
        <template slot-scope="{ row: __slotField0 }">
          <div>&#32;{{ $moment(1e3 * client.create_time).format("YYYY-MM-DD hh:mm:ss") }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="invoice_type_zh" label="订单类型" align="center"></el-table-column>
      <el-table-column prop="time" label="金额/周期" align="center" width="120">
        <template slot-scope="{ row: e }">
          <div> ￥{{ e.amount }}/{{ e.billingcycle_zh }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="payment" label="付款方式" align="center"></el-table-column>
    </el-table>
    <div class="mb-20">登录信息</div>
    <el-table class="mb-20" :data="login">
      <el-table-column prop="id" label="ID" width="180" align="center"></el-table-column>
      <el-table-column prop="create_time" label="时间" align="center">
        <template slot-scope="{ row: __slotField0 }">
          <div>&#32;{{ $moment(1e3 * client.create_time).format("YYYY-MM-DD hh:mm:ss") }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="description" label="描述" width="500" align="center"></el-table-column>
      <el-table-column prop="orgin" label="来源" align="center"></el-table-column>
      <el-table-column prop="user" label="用户名" align="center"></el-table-column>
      <el-table-column prop="ipaddr" label="IP地址" align="center"></el-table-column>
    </el-table>
  </div>
  <div class="center mt-20">
    <el-button size="small" type="primary" plain="">下载购买人信息</el-button>
  </div>
</div>
</template>

<script>
// Baseline module b8b5 in js/assistDetail~f71cff67.8995b52e.js:1:182
export default function (t, a, s) {
  "use strict";

  s.r(a);
  var e = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (s("96cf"), s("1da1")),
    c = s("db75"),
    r = {
      components: {},
      data: function () {
        return {
          id: this.$route.query.id || "",
          labelWidth: window.document.body.clientWidth > 768 ? "160px" : null,
          btnLoading: !1,
          inspection: {},
          client: {},
          agent: {},
          order: [],
          login: []
        };
      },
      created: function () {},
      mounted: function () {
        this.getData();
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var s, e;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(c["l"])({
                    id: t.id
                  });
                case 2:
                  s = a.sent, e = s.data, 200 === e.status && (t.inspection = e.data.inspection, t.client = e.data.client, t.agent = e.data.agent, t.order = e.data.order, t.login = e.data.login);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        back: function () {
          this.$router.back();
        }
      }
    },
    i = r,
    u = (s("6fb1"), s("2877")),
    o = Object(u["a"])(i, e, n, !1, null, "1a9a77de", null);
  a["default"] = o.exports;
}
</script>

<style scoped data-scope="data-v-1a9a77de">
.back-title {
  font-weight: 600;
  font-size: 16px;
  font-weight: 700;
  color: #495057;
}
.back-icon {
  font-size: 18px;
  font-weight: 700;
  cursor: pointer;
  color: #495057;
}
.bottomOperation,.bottomOperationAdd {
  position: fixed !important;
}
.center {
  text-align: center;
}
.deliver-title {
  font-size: 14px;
  color: #333;
  height: 25px;
  line-height: 25px;
  background-color: rgba(129,211,248,.23921569);
  margin: 20px 0;
  padding-left: 10px;
}
.cus-label {
  display: inline-block;
  width: 120px;
  text-align: right;
  font-size: 14px;
  color: #333;
}
.cus-value {
  font-size: 14px;
  color: #333;
}
.cus-img {
  width: 102px;
  height: 91px;
}
.flex {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -ms-flex-flow: wrap;
  flex-flow: wrap;
}
.primary-color {
  color: #2f54ea;
  cursor: pointer;
}
</style>
