<template>
<div>
  <div class="flex-between mb-20">
    <div>
      <label class="fz-14">{{ $lang.time }}：</label>
      <el-date-picker class="mr-10" size="small" type="datetimerange" :picker-options="pickerOptions" :range-separator="$lang.go" :start-placeholder="$lang.start_time" :end-placeholder="$lang.end_time" align="right" v-model="search.selectTimes"></el-date-picker>
      <el-button size="small" type="primary" :loading="pageLoading" @click="searchHandleClick">{{ $lang.search }}</el-button>
    </div>
    <div>
      <el-button size="small" type="primary" @click="addRecordVis = true">{{ $lang.add_record }}</el-button>
    </div>
  </div>
  <div v-if="pageData.list.length" class="mb-20 font-bold">{{ pageData.track_status_zh }}</div>
  <el-row class="topform_wrap">
    <el-timeline>
      <el-timeline-item v-for="(t, r) in pageData.list" :key='r + "record"' :timestamp='$moment(1e3 * t.create_time).format("YYYY-MM-DD HH:mm")' placement="top">
        <div style="position: absolute; top: -10px; left: 27px">
          <span class="fz-12 color-999 mr-10">{{ $moment(1e3 * t.create_time).format("YYYY-MM-DD HH:mm") }}</span>
          <el-button type="text" @click="supplementHandleClick(t)">{{ $lang.supplement }}</el-button>
        </div>
        <el-card class="remark_card" style="width: 98%">
          <pre class="lh-20">{{ t.des }}</pre>
          <el-timeline>
            <el-timeline-item v-for="(t, r) in t.remark" :key='r + "remark"' :timestamp='$moment(1e3 * t.create_time).format("YYYY-MM-DD HH:mm")' placement="top">
              <div style="position: absolute; top: 0; left: 27px">&#32;{{ $lang.supplement }}： <span class="fz-12 color-999 mr-10">{{ $moment(1e3 * t.create_time).format("YYYY-MM-DD HH:mm") }}</span></div>
              <pre class="lh-20">{{ t.remark }}</pre>
            </el-timeline-item>
          </el-timeline>
        </el-card>
      </el-timeline-item>
    </el-timeline>
  </el-row>
  <div class="bottomOperationAdd">
    <label class="fz-14">{{ $lang.state }}：</label>
    <el-select class="mr-10" size="small" v-model="pageData.track_status">
      <el-option :value="1" :label="$lang.to_start"></el-option>
      <el-option :value="2" :label="$lang.follow_up"></el-option>
      <el-option :value="3" :label="$lang.completed"></el-option>
    </el-select>
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save }}</el-button>
  </div>
  <el-dialog :title="addRemarkForm.id ? $lang.supplement_record : $lang.add_record" :visible="addRecordVis" width="500px" @update:visible="addRecordVis = $event" @open="addRecordOpen" @close="addRecordClose">
    <el-form v-if="addRemarkForm.id" ref="addRecordFormRef" :model="addRemarkForm" label-width="50px">
      <el-form-item prop="stime" :label="$lang.time">
        <span>{{ recordTime }}</span>
      </el-form-item>
      <el-form-item prop="remark" :label="$lang.record" :rules='{   required: true,   message: $lang.enter_record,   trigger: "blur" }'>
        <el-input type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="addRemarkForm.remark"></el-input>
      </el-form-item>
    </el-form>
    <el-form v-else ref="addRecordFormRef" :model="addRecordForm" label-width="50px">
      <el-form-item prop="stime" :label="$lang.time">
        <span>{{ recordTime }}</span>
      </el-form-item>
      <el-form-item prop="record" :label="$lang.record" :rules='{   required: true,   message: $lang.enter_record,   trigger: "blur" }'>
        <el-input type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="addRecordForm.record"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="addRecordSubmit">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="addRecordVis = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 5cdc in js/FollowStatus~31ecd969.bb318594.js:1:192
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("a2e7"),
    o = {
      data: function () {
        return {
          selectTimes: [],
          pickerOptions: {
            shortcuts: [{
              text: this.$lang.last_week,
              onClick: function (e) {
                var t = new Date(),
                  a = new Date();
                a.setTime(a.getTime() - 6048e5), e.$emit("pick", [a, t]);
              }
            }, {
              text: this.$lang.last_month,
              onClick: function (e) {
                var t = new Date(),
                  a = new Date();
                a.setTime(a.getTime() - 2592e6), e.$emit("pick", [a, t]);
              }
            }, {
              text: this.$lang.last_month_3,
              onClick: function (e) {
                var t = new Date(),
                  a = new Date();
                a.setTime(a.getTime() - 7776e6), e.$emit("pick", [a, t]);
              }
            }]
          },
          btnLoading: !1,
          pageLoading: !1,
          search: {
            uid: this.$route.query.id,
            start_time: void 0,
            end_time: void 0
          },
          pageData: {
            list: [],
            track_status: 1
          },
          addRecordVis: !1,
          recordTime: "",
          addRecordForm: {
            stime: "",
            record: "",
            uid: this.$route.query.id
          },
          addRemarkForm: {
            remark: ""
          }
        };
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      },
      mounted: function () {},
      methods: {
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.search, location.href, e.$route.query), e.pageLoading = !0, t.next = 4, Object(i["f"])(e.search);
                case 4:
                  a = t.sent, r = a.data, e.pageLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : e.pageData = r.data;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        searchHandleClick: function () {
          this.search.selectTimes && 2 === this.search.selectTimes.length ? (this.search.start_time = new Date(this.search.selectTimes[0]).getTime() / 1e3, this.search.end_time = new Date(this.search.selectTimes[1]).getTime() / 1e3) : (this.search.start_time = void 0, this.search.end_time = void 0), this.getData();
        },
        submitForm: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, t.next = 3, Object(i["g"])({
                    uid: e.search.uid,
                    track_status: e.pageData.track_status
                  });
                case 3:
                  a = t.sent, r = a.data, e.btnLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : (e.getData(), e.$message.success(r.msg));
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addRecordSubmit: function () {
          var e = this;
          this.$refs.addRecordFormRef.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s, n, o;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (e.btnLoading = !0, !e.addRemarkForm.id) {
                      t.next = 12;
                      break;
                    }
                    return t.next = 6, Object(i["b"])(e.addRemarkForm);
                  case 6:
                    r = t.sent, s = r.data, e.btnLoading = !1, 200 !== s.status ? e.$message.error(s.msg) : (e.getData(), e.$message.success(s.msg), e.addRecordVis = !1), t.next = 19;
                    break;
                  case 12:
                    return e.addRecordForm.stime = new Date().getTime() / 1e3, t.next = 15, Object(i["a"])(e.addRecordForm);
                  case 15:
                    n = t.sent, o = n.data, e.btnLoading = !1, 200 !== o.status ? e.$message.error(o.msg) : (e.getData(), e.$message.success(o.msg), e.addRecordVis = !1);
                  case 19:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        addRecordOpen: function () {
          this.addRemarkForm.id ? this.recordTime = this.$moment(new Date(1e3 * this.addRecordForm.stime).getTime()).format("YYYY-MM-DD HH:mm") : this.recordTime = this.$moment(new Date().getTime()).format("YYYY-MM-DD HH:mm");
        },
        addRecordClose: function () {
          this.addRemarkForm.id = void 0, this.$refs.addRecordFormRef.clearValidate(), this.$refs.addRecordFormRef.resetFields();
        },
        supplementHandleClick: function (e) {
          this.addRemarkForm.id = e.id, this.addRecordForm.stime = e.create_time, this.addRecordVis = !0;
        }
      },
      computed: {},
      watch: {}
    },
    c = o,
    d = (a("7853"), a("2877")),
    l = Object(d["a"])(c, r, s, !1, null, "28d5e40c", null);
  t["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-28d5e40c">
.remark_card ul {
  -webkit-padding-start: 0;
  padding-inline-start: 0;
}
::v-deep .el-button,::v-deep .el-button:focus {
  border: none;
  outline: none !important;
}
::v-deep .el-timeline-item__timestamp.is-top {
  opacity: 0;
}
::v-deep .el-dialog__footer .el-button--primary:hover {
  border: none;
}
pre {
  font-family: unset;
}
.topform_wrap {
  height: calc(100vh - 273px) !important;
}
.bottomOperationAdd {
  bottom: -20px !important;
}
</style>
