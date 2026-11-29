<template>
<div class="add-group">
  <h2>{{ "edit" === $route.query.type ? $lang.editing_group : $lang.create_group }}</h2>
  <el-form ref="form" :model="formData" :rules="rules" label-width="80px" label-position="top">
    <el-form-item prop="group_name" :label="$lang.interface_group_name">
      <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.enter_interface_group_name" v-model="formData.group_name"></el-input>
    </el-form-item>
    <el-form-item prop="mode" :label="$lang.allocation">
      <el-radio-group style="width: 100%" size="medium" v-model="formData.mode">
        <div v-for="(t, a) in modes" :key="a" style="width: 100%; margin-top: 20px">
          <el-radio :label="t.value">&#32;{{ t.name }}&#32;<span class="ml-10 gray">&#32;{{ t.desc }}&#32;</span></el-radio>
        </div>
      </el-radio-group>
    </el-form-item>
    <el-form-item :label="$lang.select_idle_interface">
      <el-transfer class="mt-10" :titles="[$lang.free_interface, $lang.selected_interface]" :data="serversData" @left-check-change="leftCheckChange" @change="rightChange" v-model="formData.sid"></el-transfer>
    </el-form-item>
  </el-form>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" @click="submit">{{ $lang.submit }}</el-button>
    <el-button size="small" type="default" @click="back">{{ $lang.get_back }}</el-button>
    <el-button size="small" type="default" @click="reset">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 0108 in js/AddGroup~31ecd969.0b17c823.js:1:89
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (r("4de4"), r("4160"), r("d81d"), r("b0c0"), r("159b"), r("5530")),
    o = r("bdf0"),
    i = {
      data: function () {
        return {
          serversData: [],
          interfaces: [],
          modes: [],
          formData: {
            group_name: "",
            sid: [],
            mode: ""
          },
          rules: {
            group_name: [{
              required: !0,
              message: this.$lang.enter_name_of_interface_group,
              trigger: "blur"
            }],
            mode: [{
              required: !0,
              message: this.$lang.select_the_assignment_method,
              trigger: "change"
            }]
          },
          noDataText: this.$lang.no_free_interface
        };
      },
      mounted: function () {
        this.getData(), this.resetTransfer();
      },
      methods: {
        resetTransfer: function () {
          document.getElementsByClassName("el-checkbox__input")[0].classList.add("is-disabled"), document.getElementsByClassName("el-checkbox__input")[0].style.visibility = "hidden", document.getElementsByClassName("el-checkbox__original")[0].disabled = !0;
        },
        rightChange: function (e) {
          var t = this;
          if (e.length > 0) {
            var r = this.serversData.filter(function (e) {
              return e.key == t.formData.sid[0];
            })[0];
            this.serversData.forEach(function (e) {
              e.type !== r.type && (e.disabled = !0);
            });
          } else this.serversData.forEach(function (e) {
            e.disabled = !1;
          });
        },
        leftCheckChange: function (e) {
          var t = this;
          if (e.length > 0) {
            var r = this.serversData.filter(function (t) {
              return t.key == e[0];
            })[0];
            this.serversData.forEach(function (e) {
              e.type !== r.type && (e.disabled = !0);
            });
          } else if (this.formData.sid.length > 0) {
            var a = this.serversData.filter(function (e) {
              return e.key == t.formData.sid[0];
            })[0];
            this.serversData.forEach(function (e) {
              e.type !== a.type && (e.disabled = !0);
            });
          } else this.serversData.forEach(function (e) {
            e.disabled = !1;
          });
        },
        getCreateGroups: function () {
          var e = this;
          Object(o["e"])().then(function (t) {
            200 === t.data.status && (e.interfaces = t.data.data.servers, e.modes = t.data.data.mode, e.$valIsNull(t.data.data.mode) || (e.formData.mode = t.data.data.mode[0].value), t.data.data.servers.length > 0 && (e.serversData = t.data.data.servers.map(function (e) {
              var t = {
                key: e.id,
                label: e.name,
                type: e.type
              };
              return t;
            })));
          });
        },
        getData: function () {
          var e = this;
          "edit" === this.$route.query.type && Object(o["i"])(this.$route.query.id).then(function (t) {
            if (200 === t.data.status && (e.interfaces = t.data.data.servers, e.modes = t.data.data.mode, e.formData.group_name = t.data.data.server_group.name, e.formData.sid = t.data.data.select_servers, e.formData.mode = t.data.data.server_group.mode, e.serversData = t.data.data.servers.map(function (e) {
              var t = {
                key: e.id,
                label: e.name,
                type: e.type
              };
              return t;
            }), t.data.data.select_servers.length > 0)) {
              var r = e.serversData.filter(function (e) {
                return e.key == t.data.data.select_servers[0];
              })[0];
              e.serversData.forEach(function (e) {
                e.type !== r.type && (e.disabled = !0);
              });
            }
          }), "add" === this.$route.query.type && this.getCreateGroups();
        },
        submit: function () {
          var e = this;
          this.$refs["form"].validate(function (t) {
            if (t) if ("add" === e.$route.query.type) Object(o["b"])(e.formData).then(function (t) {
              200 === t.data.status ? (e.$message.success(t.data.msg), e.$router.back()) : e.$message.error(t.data.msg);
            });else {
              var r = Object(s["a"])({}, e.formData, {
                id: e.$route.query.id
              });
              Object(o["j"])(r).then(function (t) {
                200 === t.data.status ? (e.$message.success(t.data.msg), e.$router.back()) : e.$message.error(t.data.msg);
              });
            }
          });
        },
        back: function () {
          this.$router.back();
        },
        reset: function () {
          var e = this;
          "add" == this.$route.query.type ? this.$nextTick(function () {
            e.$refs["form"].resetFields();
          }) : this.getData();
        }
      }
    },
    u = i,
    c = (r("e2d6"), r("2877")),
    d = Object(c["a"])(u, a, n, !1, null, "2bd0d438", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-2bd0d438">
::v-deep .el-form-item__label {
  margin-bottom: 10px;
  font-size: 14px !important;
}
.gray {
  color: #999;
}
::v-deep .el-transfer-panel .el-transfer-panel__header .el-checkbox .el-checkbox__label {
  font-size: 14px;
}
</style>
