<template>
<div>
  <el-row class="topform_wrap">
    <el-form ref="financeForm" :model="formData" label-width="150px" label-position="top">
      <el-form-item :label="$lang.phone_binding" prop="custom_invoice_id_start">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.phone_binding_active" v-model="formData.buy_product_must_bind_phone"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.compulsory_real_name_authentication" prop="certifi_isrealname">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.compulsory_real_name_authentication_active" v-model="formData.certifi_isrealname"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.product_order_style" prop="order_page_style">
        <el-select class="mt-10" size="small" v-model="formData.order_page_style">
          <el-option v-for="(t, e) in cart_themes" :key="e" :label="t" :value="t"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module e979 in js/OrderGoods~31ecd969.c53e8798.js:1:7002
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("99af"), n("c740"), n("fb6a"), n("96cf"), n("1da1")),
    c = n("2909"),
    i = n("a494"),
    u = {
      data: function () {
        return {
          now: "",
          photos: [n("a6ea"), n("baaf"), n("07c1")],
          formData: {
            buy_product_must_bind_phone: "0",
            certifi_isrealname: "0",
            order_page_style: 0
          },
          cart_themes: [],
          btnLoading: !1
        };
      },
      methods: {
        photoListFunc: function () {
          var t = this,
            e = this.photos.concat(),
            n = e.findIndex(function (e) {
              return e === t.now;
            });
          if (n > -1) {
            var r = e.slice(0, n),
              a = e.slice(n);
            e = [].concat(Object(c["a"])(a), Object(c["a"])(r));
          }
          return e;
        },
        saveClickPicSrc: function (t) {
          this.now = t;
        },
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["c"])();
                case 2:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.formData = r.data, t.cart_themes = r.data.cart_themes;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submitForm: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(i["d"])(t.formData);
                case 3:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message({
                    message: r.msg,
                    type: "error"
                  }) : (t.$message({
                    message: r.msg,
                    type: "success"
                  }), t.getData()), t.btnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        resetForm: function () {
          this.getData();
        }
      },
      created: function () {
        this.getData();
      },
      computed: {
        photoList: function () {
          var t = this,
            e = this.photos.concat(),
            n = e.findIndex(function (e) {
              return e === t.now;
            });
          if (n > -1) {
            var r = e.slice(0, n),
              a = e.slice(n);
            e = [].concat(Object(c["a"])(a), Object(c["a"])(r));
          }
          return e;
        }
      }
    },
    f = u,
    s = (n("d5b8a"), n("2877")),
    l = Object(s["a"])(f, r, a, !1, null, "e7cd471a", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-e7cd471a">
.order_page_img {
  width: 600px;
}
@media screen and (max-width:725px) {
  .order_page_img {
    width: 260px;
  }
}
</style>
