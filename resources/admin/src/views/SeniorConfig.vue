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
    s = (n("4de4"), n("4160"), n("caad"), n("45fc"), n("a434"), n("a9e3"), n("2532"), n("9911"), n("159b")),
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
        async getData() {
          this.pageLoading = true;
          const {data} = await Object(r["e"])({pid: this.pid});
          this.pageLoading = false;
          if (data.status !== 200) return false;
          this.pageData = data.data;
          const setSelection = item => {
            item.btnLoading = false;
            item.selecetedSubIds = [];
            for (const id in item.sub_id) {
              item.selecetedSubIds.push(Number(id));
              this.setSubValue(id, item);
            }
            this.$set(item, "selectedOption", this.defatulOptionnSet(item));
          };
          (this.pageData.link || []).forEach(link => {
            setSelection(link);
            (link.result || []).forEach(setSelection);
          });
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
        async linkRemove(link, index) {
          if (!link.id) {
            this.pageData.link.splice(index, 1);
            return;
          }
          link.btnLoading = true;
          this.$forceUpdate();
          const {data} = await Object(r["j"])({id: link.id});
          link.btnLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData();
          }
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
        async resultAdd(link, index) {
          link.result.push({
            config_id: undefined,
            id: undefined,
            relation: undefined,
            sub_id: {},
            selectedOption: {},
            selecetedSubIds: []
          });
        },
        async resultRemove(link, result, index) {
          if (!result.id) {
            link.result.splice(index, 1);
            return;
          }
          result.btnLoading = true;
          this.$forceUpdate();
          const {data} = await Object(r["n"])({id: result.id});
          result.btnLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.getData();
            this.$message.success(data.msg);
          }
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
        async addConditon() {
          const condition = {
            config_id: this.formData.new_cid,
            relation: this.formData.new_relation,
            sub_id: [],
            result: []
          };
          const quantityTypes = [4, 7, 9, 11, 14, 15, 16, 17, 18, 19];
          if (quantityTypes.includes(this.addselectedOption.option_type)) {
            (this.addselectedOption.sub_options || []).forEach(option => {
              condition.sub_id[option.id] = {};
              this.$set(condition.sub_id[option.id], "qty_minimum", option.option_value[0]);
              this.$set(condition.sub_id[option.id], "qty_maximum", option.option_value[1]);
            });
          } else {
            (this.addselecetedSubIds || []).forEach(id => {
              condition.sub_id[id] = {};
              this.$set(condition.sub_id[id], "qty_minimum", 0);
              this.$set(condition.sub_id[id], "qty_maximum", 0);
            });
          }
          (this.addLinksResult || []).forEach((item, index) => {
            const result = condition.result[index] = {};
            this.$set(result, "config_id", item.result_new_cid);
            this.$set(result, "relation", item.result_new_relation);
            if (quantityTypes.includes(item.resultaddselectedOption.option_type)) {
              (item.resultaddselectedOption.sub_options || []).forEach(option => {
                this.$set(result, "sub_id", {});
                result.sub_id[option.id] = {};
                this.$set(result.sub_id[option.id], "qty_minimum", option.option_value[0]);
                this.$set(result.sub_id[option.id], "qty_maximum", option.option_value[1]);
              });
            } else {
              (item.resultaddselecetedSubIds || []).forEach(id => {
                this.$set(result, "sub_id", {});
                result.sub_id[id] = {};
                this.$set(result.sub_id[id], "qty_minimum", 0);
                this.$set(result.sub_id[id], "qty_maximum", 0);
              });
            }
          });
          this.btnLoading = true;
          const {data} = await Object(r["b"])(this.$qs.stringify(condition));
          this.btnLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.getData();
            this.clearFormData();
            this.$message.success(data.msg);
          }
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
        async submit() {
          const quantityTypes = [4, 7, 9, 11, 14, 15, 16, 17, 18, 19];
          const setQuantity = (subIds, id, values) => {
            subIds[id] = {};
            this.$set(subIds[id], "qty_minimum", values[0]);
            this.$set(subIds[id], "qty_maximum", values[1]);
          };
          const setQuantityOptions = (subIds, option) => {
            (option.sub_options || []).forEach(item => setQuantity(subIds, item.id, item.option_value));
          };
          const setLinkFields = (target, item) => {
            this.$set(target, "config_id", item.config_id);
            this.$set(target, "relation", item.relation);
            this.$set(target, "sub_id", {});
            if (quantityTypes.includes(item.selectedOption.option_type)) {
              setQuantityOptions(target.sub_id, item.selectedOption);
            } else {
              for (const id in item.sub_id) setQuantity(target.sub_id, id, [0, 0]);
            }
          };
          this.formData.link = [];
          (this.pageData.link || []).forEach(link => {
            if (!link.id) return;
            const target = this.formData.link[link.id] = {};
            setLinkFields(target, link);
            this.$set(target, "result", {});
            this.$set(target, "new_result", {});
            (link.result || []).forEach((result, index) => {
              if (result.id) {
                setLinkFields(target.result[result.id] = {}, result);
              } else {
                const newIndex = index - link.result.filter(item => item.id).length;
                setLinkFields(target.new_result[newIndex] = {}, result);
              }
            });
          });
          const useQuantity = quantityTypes.includes(this.addselectedOption.option_type);
          this.formData.new_subid = [];
          if (useQuantity) {
            setQuantityOptions(this.formData.new_subid, this.addselectedOption);
          } else {
            (this.addselecetedSubIds || []).forEach(id => setQuantity(this.formData.new_subid, id, [0, 0]));
          }
          (this.addLinksResult || []).forEach((item, index) => {
            const result = this.formData.result[index] = {};
            this.$set(result, "new_cid", item.result_new_cid);
            this.$set(result, "new_relation", item.result_new_relation);
            const useQuantity = quantityTypes.includes(item.resultaddselectedOption.option_type);
            this.$set(result, "new_subid", {});
            if (useQuantity) {
              setQuantityOptions(result.new_subid, item.resultaddselectedOption);
            } else {
              (item.resultaddselecetedSubIds || []).forEach(id => setQuantity(result.new_subid, id, [0, 0]));
            }
          });
          let hasMatchingLink = false;
          for (const id in this.formData.link) {
            const link = this.formData.link[id];
            for (const resultId in link.result) {
              if (link.result[resultId].config_id === link.config_id) hasMatchingLink = true;
            }
            if (link.new_result) {
              for (const resultId in link.new_result) {
                if (link.new_result[resultId].config_id === link.config_id) hasMatchingLink = true;
              }
            }
          }
          const hasMatchingResult = this.formData.result.some(result => result.new_cid === this.formData.new_cid);
          if ((hasMatchingResult && this.formData.new_cid) || hasMatchingLink) {
            this.$message.error(this.$lang.causal_configuration_item_tips_text);
            return;
          }
          this.btnLoading = true;
          const {data} = await Object(r["d"])(this.$qs.stringify(this.formData));
          this.btnLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.getData();
            this.clearFormData();
            this.$message.success(data.msg);
          }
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
