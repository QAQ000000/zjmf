<template>
<div class="box">
  <h2>{{ $lang.advanced_configuration }}</h2>
  <el-divider></el-divider>
  <div v-if="!pageData.link.length &amp;&amp; pageLoading" class="tac mb-20"><i class="el-icon-loading"></i>&#32;{{ $lang.data_loading }}... </div>
  <el-row v-if="!pageLoading" class="mb-20">
    <el-col class="tac" :xs="24" :sm="24" :lg="12">{{ $lang.condition }}</el-col>
    <el-col class="tac" :xs="24" :sm="24" :lg="12">{{ $lang.result }}</el-col>
  </el-row>
  <el-row v-for="(linkItem, i) in pageData.link" :key='"relate" + i' class="mb-20 senior-config-election" :gutter="50">
    <el-col :xs="24" :sm="24" :lg="12">
      <el-row :gutter="10">
        <el-col :span="10">
          <el-select style="width: 100%" size="small" filterable="" :placeholder="$lang.please_choose" @change="optionChange(linkItem)" v-model="linkItem.config_id">
            <el-option v-for="(t, e) in pageData.options" :key='"option" + e' :label="t.option_name" :value="t.id"></el-option>
          </el-select>
        </el-col>
        <el-col :span="4">
          <el-select style="width: 100%" size="small" :placeholder="$lang.please_choose" v-model="linkItem.relation">
            <el-option :label="$lang.be_equal_to" value="seq"></el-option>
            <el-option :label="$lang.not_equal_to" value="sneq"></el-option>
          </el-select>
        </el-col>
        <el-col :span="10">
          <div v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(linkItem.selectedOption.option_type)">
            <el-row v-for="(sliderItem, i) in linkItem.selectedOption.sub_options" :key='"conslider" + i' type="flex" justify="space-between">
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.minInput"></el-input-number>
              <el-slider class="quantity_box_slider" style="width: 80%" range="" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" :disabled="sliderItem.qty_minimum === sliderItem.qty_maximum" @change='sliderChange(sliderItem, "slider")' v-model="sliderItem.option_value"></el-slider>
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.maxInput"></el-input-number>
            </el-row>
          </div>
          <div v-else>
            <el-select style="width: 100%" size="small" multiple="" :placeholder="$lang.please_choose" @change="subChange(linkItem)" v-model="linkItem.selecetedSubIds">
              <el-option v-for="(t, e) in linkItem.selectedOption.sub_options" :key='"conselect" + e' :label="t.option_name" :value="t.id"></el-option>
            </el-select>
          </div>
        </el-col>
      </el-row>
    </el-col>
    <el-col :xs="22" :sm="22" :lg="10">
      <el-row v-for="(resultItem, a) in linkItem.result" :key='"result" + a' class="mb-10" :gutter="10">
        <el-col :span="9">
          <el-select style="width: 100%" size="small" filterable="" :placeholder="$lang.please_choose" @change="optionChange(resultItem)" v-model="resultItem.config_id">
            <el-option v-for="(t, e) in pageData.options" :key='"option" + e' :label="t.option_name" :value="t.id"></el-option>
          </el-select>
        </el-col>
        <el-col :span="4">
          <el-select style="width: 100%" size="small" :placeholder="$lang.please_choose" v-model="resultItem.relation">
            <el-option :label="$lang.be_equal_to" value="seq"></el-option>
            <el-option v-if="![4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(resultItem.selectedOption.option_type)" :label="$lang.not_equal_to" value="sneq"></el-option>
          </el-select>
        </el-col>
        <el-col :span="9">
          <div v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(resultItem.selectedOption.option_type)">
            <el-row v-for="(sliderItem, i) in resultItem.selectedOption.sub_options" :key='"resslider" + i' type="flex" justify="space-between">
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.minInput"></el-input-number>
              <el-slider class="quantity_box_slider" style="width: 70%" range="" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" :disabled="sliderItem.qty_minimum === sliderItem.qty_maximum" @change='sliderChange(sliderItem, "slider")' v-model="sliderItem.option_value"></el-slider>
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.maxInput"></el-input-number>
            </el-row>
          </div>
          <div v-else>
            <el-select style="width: 100%" size="small" multiple="" :placeholder="$lang.please_choose" @change="subChange(resultItem)" v-model="resultItem.selecetedSubIds">
              <el-option v-for="(t, e) in resultItem.selectedOption.sub_options" :key='"resselect" + e' :label="t.option_name" :value="t.id"></el-option>
            </el-select>
          </div>
        </el-col>
        <el-col style="line-height: 32px" :span="2">
          <span v-if="linkItem.result.length &gt; 1 &amp;&amp; (!resultItem.id || linkItem.result.filter(function (t) {   return t.id; }).length &gt; 1)">
            <i v-if="resultItem.btnLoading" class="el-icon-loading"></i>
            <i v-else class="el-icon-minus cursor-pointer" @click="resultRemove(linkItem, resultItem, a)"></i>
          </span>
          <span v-if="a === linkItem.result.length - 1">
            <i class="el-icon-plus cursor-pointer" @click="resultAdd(linkItem, resultItem)"></i>
          </span>
        </el-col>
      </el-row>
    </el-col>
    <el-col style="line-height: 35px" :span="2">
      <i v-if="linkItem.btnLoading" class="el-icon-loading"></i>
      <i v-else class="el-icon-remove opt-icon" @click="linkRemove(linkItem, i)"></i>
    </el-col>
  </el-row>
  <el-row v-if="!pageLoading" class="mb-20 senior-config-election" :gutter="50">
    <el-col :xs="24" :sm="24" :lg="12">
      <el-row :gutter="10">
        <el-col :span="10">
          <el-select style="width: 100%" size="small" filterable="" clearable="" :placeholder="$lang.please_choose" @change="addoptionChange" v-model="formData.new_cid">
            <el-option v-for="(t, e) in pageData.options" :key='"option" + e' :label="t.option_name" :value="t.id"></el-option>
          </el-select>
        </el-col>
        <el-col :span="4">
          <el-select style="width: 100%" size="small" clearable="" :placeholder="$lang.please_choose" v-model="formData.new_relation">
            <el-option :label="$lang.be_equal_to" value="seq"></el-option>
            <el-option :label="$lang.not_equal_to" value="sneq"></el-option>
          </el-select>
        </el-col>
        <el-col :span="10">
          <div v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(addselectedOption.option_type)">
            <el-row v-for="(sliderItem, i) in addselectedOption.sub_options" :key='"conslider" + i' type="flex" justify="space-between">
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.minInput"></el-input-number>
              <el-slider class="quantity_box_slider" style="width: 80%" range="" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" :disabled="sliderItem.qty_minimum === sliderItem.qty_maximum" @change='sliderChange(sliderItem, "slider")' v-model="sliderItem.option_value"></el-slider>
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.maxInput"></el-input-number>
            </el-row>
          </div>
          <div v-else>
            <el-select style="width: 100%" size="small" multiple="" clearable="" :placeholder="$lang.please_choose" v-model="addselecetedSubIds">
              <el-option v-for="(t, e) in addselectedOption.sub_options" :key='"conselect" + e' :label="t.option_name" :value="t.id"></el-option>
            </el-select>
          </div>
        </el-col>
      </el-row>
    </el-col>
    <el-col :xs="22" :sm="22" :lg="10">
      <el-row v-for="(addResItem, i) in addLinksResult" :key='"addRes" + i' class="mb-10" :gutter="10">
        <el-col :span="9">
          <el-select style="width: 100%" size="small" filterable="" clearable="" :placeholder="$lang.please_choose" @change="addresultoptionChange(addResItem)" v-model="addResItem.result_new_cid">
            <el-option v-for="(t, e) in pageData.options" :key='"option" + e' :label="t.option_name" :value="t.id"></el-option>
          </el-select>
        </el-col>
        <el-col :span="4">
          <el-select style="width: 100%" size="small" clearable="" :placeholder="$lang.please_choose" v-model="addResItem.result_new_relation">
            <el-option :label="$lang.be_equal_to" value="seq"></el-option>
            <el-option v-if="![4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(addResItem.resultaddselectedOption.option_type)" :label="$lang.not_equal_to" value="sneq"></el-option>
          </el-select>
        </el-col>
        <el-col :span="9">
          <div v-if="[4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(addResItem.resultaddselectedOption.option_type)">
            <el-row v-for="(sliderItem, i) in addResItem.resultaddselectedOption.sub_options" :key='"resslider" + i' type="flex" justify="space-between">
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.minInput"></el-input-number>
              <el-slider class="quantity_box_slider" style="width: 70%" range="" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" :disabled="sliderItem.qty_minimum === sliderItem.qty_maximum" @change='sliderChange(sliderItem, "slider")' v-model="sliderItem.option_value"></el-slider>
              <el-input-number size="small" :min="sliderItem.qty_minimum" :max="sliderItem.qty_maximum" @change='sliderChange(sliderItem, "input")' v-model="sliderItem.maxInput"></el-input-number>
            </el-row>
          </div>
          <div v-else>
            <el-select style="width: 100%" size="small" multiple="" clearable="" :placeholder="$lang.please_choose" v-model="addResItem.resultaddselecetedSubIds">
              <el-option v-for="(t, e) in addResItem.resultaddselectedOption.sub_options" :key='"resselect" + e' :label="t.option_name" :value="t.id"></el-option>
            </el-select>
          </div>
        </el-col>
        <el-col style="line-height: 32px" :span="2">
          <span v-if="addLinksResult.length &gt; 1">
            <i class="el-icon-minus cursor-pointer" @click="addResItemRemove(i)"></i>
          </span>
          <span v-if="i === addLinksResult.length - 1">
            <i class="el-icon-plus cursor-pointer" @click="addResItemAdd"></i>
          </span>
        </el-col>
      </el-row>
    </el-col>
    <el-col style="line-height: 35px" :span="2"></el-col>
  </el-row>
  <div v-if="!pageLoading" class="tac mt-20">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submit">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="cancel">{{ $lang.cancel }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module b0e2 in js/SeniorConfig~31ecd969.48fb543e.js:1:5078
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var i = __adminRender0,
    a = __adminStaticRenderFns0,
    s = (n("4de4"), n("4160"), n("caad"), n("45fc"), n("a434"), n("a9e3"), n("2532"), n("9911"), n("159b"), n("96cf"), n("1da1")),
    r = n("f421"),
    o = n("019f3"),
    u = {
      metaInfo: {
        title: window.zjmf_cw_lang.advanced_configuration
      },
      data: function () {
        return {
          pid: this.$route.query.id,
          pageData: {
            link: [],
            options: []
          },
          pageLoading: !1,
          btnLoading: !1,
          formData: {
            link: [],
            new_cid: "",
            new_relation: [],
            new_subid: [],
            result: []
          },
          addselectedOption: {},
          addselecetedSubIds: [],
          addLinksResult: [{
            result_new_cid: "",
            result_new_relation: "",
            resultaddselectedOption: {},
            resultaddselecetedSubIds: []
          }]
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.pageLoading = !0, e.next = 3, Object(r["e"])({
                    pid: t.pid
                  });
                case 3:
                  if (n = e.sent, i = n.data, t.pageLoading = !1, 200 === i.status) {
                    e.next = 8;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 8:
                  t.pageData = i.data, (t.pageData.link || []).forEach(function (e) {
                    for (var n in e.btnLoading = !1, e.selecetedSubIds = [], e.sub_id) e.selecetedSubIds.push(Number(n)), t.setSubValue(n, e);
                    t.$set(e, "selectedOption", t.defatulOptionnSet(e)), (e.result || []).forEach(function (e) {
                      for (var n in e.btnLoading = !1, e.selecetedSubIds = [], e.sub_id) e.selecetedSubIds.push(Number(n)), t.setSubValue(n, e);
                      t.$set(e, "selectedOption", t.defatulOptionnSet(e));
                    });
                  });
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        setSubValue: function (t, e) {
          var n = this;
          (this.pageData.options || []).forEach(function (i) {
            [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(i.option_type) && (i.sub_options || []).forEach(function (i) {
              Number(t) === i.id && (n.$set(i, "option_value", [Number(e.sub_id[t].qty_minimum), Number(e.sub_id[t].qty_maximum)]), n.$set(i, "minInput", Number(e.sub_id[t].qty_minimum)), n.$set(i, "maxInput", Number(e.sub_id[t].qty_maximum)));
            });
          });
        },
        defatulOptionnSet: function (t) {
          var e = {};
          return (this.pageData.options || []).forEach(function (n) {
            t.config_id === n.id && (e = Object(o["a"])(n));
          }), e;
        },
        linkAdd: function () {
          this.pageData.link.push({
            config_id: this.pageData.options.length ? this.pageData.options[0].id : 0,
            id: void 0,
            relation: "seq",
            result: [{
              config_id: this.pageData.options.length ? this.pageData.options[0].id : 0,
              id: void 0,
              relation: "seq",
              sub_id: {},
              selectedOption: this.pageData.options.length ? this.pageData.options[0] : [],
              selecetedSubIds: []
            }],
            sub_id: {},
            selectedOption: this.pageData.options.length ? this.pageData.options[0] : [],
            selecetedSubIds: []
          });
        },
        linkRemove: function (t, e) {
          var n = this;
          return Object(s["a"])(regeneratorRuntime.mark(function i() {
            var a, s;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  if (!t.id) {
                    i.next = 11;
                    break;
                  }
                  return t.btnLoading = !0, n.$forceUpdate(), i.next = 5, Object(r["j"])({
                    id: t.id
                  });
                case 5:
                  a = i.sent, s = a.data, t.btnLoading = !1, 200 !== s.status ? n.$message.error(s.msg) : (n.$message.success(s.msg), n.getData()), i.next = 12;
                  break;
                case 11:
                  n.pageData.link.splice(e, 1);
                case 12:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        optionChange: function (t) {
          t.selecetedSubIds = [], (this.pageData.options || []).forEach(function (e) {
            if (t.config_id === e.id) {
              var n = Object(o["a"])(e);
              e.sub_options[0] && (n.sub_options[0].maxInput = e.sub_options[0].qty_maximum, n.sub_options[0].minInput = e.sub_options[0].qty_minimum, n.sub_options[0].option_value = [e.sub_options[0].qty_minimum, e.sub_options[0].qty_maximum]), t.selectedOption = n;
            }
          });
        },
        subChange: function (t) {
          this.$forceUpdate();
          var e = [];
          for (var n in t.sub_id) e.push(n), t.selecetedSubIds.includes(n) || delete t.sub_id[n];
          (t.selecetedSubIds || []).forEach(function (n) {
            e.includes(n) || (t.sub_id[n] = {
              qty_maximum: "0",
              qty_minimum: "0"
            });
          });
        },
        resultAdd: function (t, e) {
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.result.push({
                    config_id: void 0,
                    id: void 0,
                    relation: void 0,
                    sub_id: {},
                    selectedOption: {},
                    selecetedSubIds: []
                  });
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        resultRemove: function (t, e, n) {
          var i = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var s, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (!e.id) {
                    a.next = 11;
                    break;
                  }
                  return e.btnLoading = !0, i.$forceUpdate(), a.next = 5, Object(r["n"])({
                    id: e.id
                  });
                case 5:
                  s = a.sent, o = s.data, e.btnLoading = !1, 200 !== o.status ? i.$message.error(o.msg) : (i.getData(), i.$message.success(o.msg)), a.next = 12;
                  break;
                case 11:
                  t.result.splice(n, 1);
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        addoptionChange: function () {
          var t = this;
          this.addselecetedSubIds = [], (this.pageData.options || []).forEach(function (e) {
            if (t.formData.new_cid === e.id) {
              var n = Object(o["a"])(e);
              e.sub_options[0].qty_maximum && (n.sub_options[0].maxInput = e.sub_options[0].qty_maximum, n.sub_options[0].minInput = e.sub_options[0].qty_minimum, n.sub_options[0].option_value = [e.sub_options[0].qty_minimum, e.sub_options[0].qty_maximum]), t.addselectedOption = n;
            }
          });
        },
        addresultoptionChange: function (t) {
          t.resultaddselecetedSubIds = [], (this.pageData.options || []).forEach(function (e) {
            if (t.result_new_cid === e.id) {
              var n = Object(o["a"])(e);
              e.sub_options[0] && (n.sub_options[0].maxInput = e.sub_options[0].qty_maximum, n.sub_options[0].minInput = e.sub_options[0].qty_minimum, n.sub_options[0].option_value = [e.sub_options[0].qty_maximum, e.sub_options[0].qty_minimum]), t.resultaddselectedOption = n;
            }
          });
        },
        addConditon: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, i, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return n = {
                    config_id: t.formData.new_cid,
                    relation: t.formData.new_relation,
                    sub_id: [],
                    result: []
                  }, [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(t.addselectedOption.option_type) ? (n.sub_id = [], (t.addselectedOption.sub_options || []).forEach(function (e) {
                    n.sub_id[e.id] = {}, t.$set(n.sub_id[e.id], "qty_minimum", e.option_value[0]), t.$set(n.sub_id[e.id], "qty_maximum", e.option_value[1]);
                  })) : (n.sub_id = [], (t.addselecetedSubIds || []).forEach(function (e) {
                    n.sub_id[e] = {}, t.$set(n.sub_id[e], "qty_minimum", 0), t.$set(n.sub_id[e], "qty_maximum", 0);
                  })), (t.addLinksResult || []).forEach(function (e, i) {
                    n.result[i] = {}, t.$set(n.result[i], "config_id", e.result_new_cid), t.$set(n.result[i], "relation", e.result_new_relation), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.resultaddselectedOption.option_type) ? (e.resultaddselectedOption.sub_options || []).forEach(function (e) {
                      t.$set(n.result[i], "sub_id", {}), n.result[i].sub_id[e.id] = {}, t.$set(n.result[i].sub_id[e.id], "qty_minimum", e.option_value[0]), t.$set(n.result[i].sub_id[e.id], "qty_maximum", e.option_value[1]);
                    }) : (e.resultaddselecetedSubIds || []).forEach(function (e) {
                      t.$set(n.result[i], "sub_id", {}), n.result[i].sub_id[e] = {}, t.$set(n.result[i].sub_id[e], "qty_minimum", 0), t.$set(n.result[i].sub_id[e], "qty_maximum", 0);
                    });
                  }), t.btnLoading = !0, e.next = 6, Object(r["b"])(t.$qs.stringify(n));
                case 6:
                  i = e.sent, a = i.data, t.btnLoading = !1, 200 !== a.status ? t.$message.error(a.msg) : (t.getData(), t.clearFormData(), t.$message.success(a.msg));
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addResItemRemove: function (t) {
          this.addLinksResult.splice(t, 1), this.formData.result.splice(t, 1);
        },
        addResItemAdd: function () {
          this.addLinksResult.push({
            result_new_cid: "",
            result_new_relation: "",
            resultaddselectedOption: {},
            resultaddselecetedSubIds: []
          });
        },
        submit: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, i, a, s, o, u, l;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (i in t.formData.link = [], (t.pageData.link || []).forEach(function (e) {
                    if (e.id) {
                      if (t.formData.link[e.id] = {}, t.$set(t.formData.link[e.id], "config_id", e.config_id), t.$set(t.formData.link[e.id], "relation", e.relation), t.$set(t.formData.link[e.id], "sub_id", {}), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.selectedOption.option_type)) (e.selectedOption.sub_options || []).forEach(function (n) {
                        t.formData.link[e.id].sub_id[n.id] = {}, t.$set(t.formData.link[e.id].sub_id[n.id], "qty_minimum", n.option_value[0]), t.$set(t.formData.link[e.id].sub_id[n.id], "qty_maximum", n.option_value[1]);
                      });else for (var n in e.sub_id) t.formData.link[e.id].sub_id[n] = {}, t.$set(t.formData.link[e.id].sub_id[n], "qty_minimum", 0), t.$set(t.formData.link[e.id].sub_id[n], "qty_maximum", 0);
                      t.$set(t.formData.link[e.id], "result", {}), t.$set(t.formData.link[e.id], "new_result", {}), (e.result || []).forEach(function (n, i) {
                        if (n.id) {
                          if (t.formData.link[e.id].result[n.id] = {}, t.$set(t.formData.link[e.id].result[n.id], "config_id", n.config_id), t.$set(t.formData.link[e.id].result[n.id], "relation", n.relation), t.$set(t.formData.link[e.id].result[n.id], "sub_id", {}), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(n.selectedOption.option_type)) (n.selectedOption.sub_options || []).forEach(function (i) {
                            t.formData.link[e.id].result[n.id].sub_id[i.id] = {}, t.$set(t.formData.link[e.id].result[n.id].sub_id[i.id], "qty_minimum", i.option_value[0]), t.$set(t.formData.link[e.id].result[n.id].sub_id[i.id], "qty_maximum", i.option_value[1]);
                          });else for (var a in n.sub_id) t.formData.link[e.id].result[n.id].sub_id[a] = {}, t.$set(t.formData.link[e.id].result[n.id].sub_id[a], "qty_minimum", 0), t.$set(t.formData.link[e.id].result[n.id].sub_id[a], "qty_maximum", 0);
                        } else if (t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length] = {}, t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length], "config_id", n.config_id), t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length], "relation", n.relation), t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length], "sub_id", {}), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(n.selectedOption.option_type)) (n.selectedOption.sub_options || []).forEach(function (n) {
                          t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                            return t.id;
                          }).length].sub_id[n.id] = {}, t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                            return t.id;
                          }).length].sub_id[n.id], "qty_minimum", n.option_value[0]), t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                            return t.id;
                          }).length].sub_id[n.id], "qty_maximum", n.option_value[1]);
                        });else for (var s in n.sub_id) t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length].sub_id[s] = {}, t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length].sub_id[s], "qty_minimum", 0), t.$set(t.formData.link[e.id].new_result[i - e.result.filter(function (t) {
                          return t.id;
                        }).length].sub_id[s], "qty_maximum", 0);
                      });
                    }
                  }), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(t.addselectedOption.option_type) ? (t.formData.new_subid = [], (t.addselectedOption.sub_options || []).forEach(function (e) {
                    t.formData.new_subid[e.id] = {}, t.$set(t.formData.new_subid[e.id], "qty_minimum", e.option_value[0]), t.$set(t.formData.new_subid[e.id], "qty_maximum", e.option_value[1]);
                  })) : (t.formData.new_subid = [], (t.addselecetedSubIds || []).forEach(function (e) {
                    t.formData.new_subid[e] = {}, t.$set(t.formData.new_subid[e], "qty_minimum", 0), t.$set(t.formData.new_subid[e], "qty_maximum", 0);
                  })), (t.addLinksResult || []).forEach(function (e, n) {
                    t.formData.result[n] = {}, t.$set(t.formData.result[n], "new_cid", e.result_new_cid), t.$set(t.formData.result[n], "new_relation", e.result_new_relation), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.resultaddselectedOption.option_type) ? (t.$set(t.formData.result[n], "new_subid", {}), (e.resultaddselectedOption.sub_options || []).forEach(function (e) {
                      t.formData.result[n].new_subid[e.id] = {}, t.$set(t.formData.result[n].new_subid[e.id], "qty_minimum", e.option_value[0]), t.$set(t.formData.result[n].new_subid[e.id], "qty_maximum", e.option_value[1]);
                    })) : (t.$set(t.formData.result[n], "new_subid", {}), (e.resultaddselecetedSubIds || []).forEach(function (e) {
                      t.formData.result[n].new_subid[e] = {}, t.$set(t.formData.result[n].new_subid[e], "qty_minimum", 0), t.$set(t.formData.result[n].new_subid[e], "qty_maximum", 0);
                    }));
                  }), n = !1, t.formData.link) {
                    for (a in t.formData.link[i].result) t.formData.link[i].result[a].config_id === t.formData.link[i].config_id && (n = !0);
                    if (t.formData.link[i].new_result) for (s in t.formData.link[i].new_result) t.formData.link[i].new_result[s].config_id === t.formData.link[i].config_id && (n = !0);
                  }
                  if (o = t.formData.result.some(function (e) {
                    return e.new_cid === t.formData.new_cid;
                  }), !o || !t.formData.new_cid) {
                    e.next = 11;
                    break;
                  }
                  t.$message.error(t.$lang.causal_configuration_item_tips_text), e.next = 22;
                  break;
                case 11:
                  if (!n) {
                    e.next = 15;
                    break;
                  }
                  t.$message.error(t.$lang.causal_configuration_item_tips_text), e.next = 22;
                  break;
                case 15:
                  return t.btnLoading = !0, e.next = 18, Object(r["d"])(t.$qs.stringify(t.formData));
                case 18:
                  u = e.sent, l = u.data, t.btnLoading = !1, 200 !== l.status ? t.$message.error(l.msg) : (t.getData(), t.clearFormData(), t.$message.success(l.msg));
                case 22:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        cancel: function () {
          this.$router.push({
            path: "/edit-product",
            query: {
              id: this.pid
            }
          });
        },
        clearFormData: function () {
          this.formData.new_cid = "", this.formData.new_relation = "", this.addselecetedSubIds = [], this.addselectedOption = {}, this.addLinksResult = [{
            result_new_cid: "",
            result_new_relation: "",
            resultaddselectedOption: {},
            resultaddselecetedSubIds: []
          }];
        },
        sliderChange: function (t, e) {
          if ("input" === e) {
            if (t.minInput > t.maxInput) {
              var n = t.minInput;
              t.minInput = t.maxInput, t.maxInput = n;
            }
            t.option_value = [t.minInput, t.maxInput];
          } else "slider" === e && (t.minInput = t.option_value[0], t.maxInput = t.option_value[1]);
        }
      },
      created: function () {
        this.getData();
      }
    },
    l = u,
    c = (n("7ce4"), n("2877")),
    d = Object(c["a"])(l, i, a, !1, null, "13c33111", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-13c33111">
::v-deep .el-input-number {
  width: 30px;
}
::v-deep .el-input-number .el-input-number__decrease,::v-deep .el-input-number .el-input-number__increase {
  display: none;
}
::v-deep .el-input-number .el-input>.el-input__inner {
  padding: 0;
  text-align: center !important;
}
.opt-icon {
  color: #66b1ff;
  font-size: 24px;
  cursor: pointer;
}
.opt-icon:hover {
  color: #a6ccf3;
}
</style>
