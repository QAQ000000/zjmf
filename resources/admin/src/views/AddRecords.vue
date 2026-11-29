<template>
<div class="add-records">
  <h2>{{ $lang.real_name_authentication_record }}</h2>
  <el-form ref="form" class="overflowX" :model="formData" :rules="rules" label-width="120px">
    <el-form-item :label="$lang.select_authentication_type" prop="type">
      <el-select style="width: 250px" size="small" :placeholder="$lang.select_authentication_type_tip" @change="changeType" v-model="formData.type">
        <el-option v-for="t in autTypes" :key="t.value" :label="t.label" :value="t.value"></el-option>
      </el-select>
    </el-form-item>
    <el-form-item v-if="formData.type" :label="$lang.select_authentication_method" prop="certifi_type">
      <el-select style="width: 250px" size="small" :placeholder="$lang.select_authentication_method_tip" v-model="formData.certifi_type">
        <el-option v-for="t in autMethods" :key="t.value" :label="t.name" :value="t.value"></el-option>
      </el-select>
    </el-form-item>
    <div v-for="(item, l) in customer" :key="l">
      <el-form-item v-if='formData.type &amp;&amp; "text" == item.type' :label='item.title + "："' :prop="item.field">
        <el-input style="width: 250px" size="small" :placeholder="item.tip" @input="inputChange" v-model="formData[item.field]"></el-input>
      </el-form-item>
      <el-form-item v-if='formData.type &amp;&amp; "file" == item.type' :label='item.title + "："' :prop="item.field">
        <el-upload class="upload-demo" :data="{   key: item.field }" :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess">
          <el-button size="small" type="primary">{{ $lang.upload_files }}</el-button>
        </el-upload>
      </el-form-item>
    </div>
    <el-form-item v-if="formData.type &amp;&amp; 1 == formData.type" :label='$lang.real_user_name + "："' prop="auth_real_name">
      <el-input :key="tempIndex" style="width: 250px" size="small" :placeholder="$lang.please_enter_real_user_name" v-model="formData.auth_real_name"></el-input>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 1 == formData.type" :label='$lang.document_type + "："' prop="cardType">
      <el-input style="width: 250px" size="small" disabled="" :placeholder="$lang.document_type_tip" v-model="formData.cardType"></el-input>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 1 == formData.type" :label='$lang.ID_card_type + "："' prop="auth_card_type">
      <el-radio-group v-model="formData.auth_card_type">
        <el-radio :label="1">{{ $lang.mainland }}</el-radio>
        <el-radio :label="0">{{ $lang.other_regions }}</el-radio>
      </el-radio-group>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 2 == formData.type" :label='$lang.enterprise_name + "："' prop="company_name">
      <el-input :key="tempIndex" style="width: 250px" size="small" :placeholder="$lang.enterprise_name_tip" v-model="formData.company_name"></el-input>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 2 == formData.type" :label='$lang.business_license_of_a_corporation + "："' prop="company_organ_code">
      <el-input style="width: 250px" size="small" :placeholder="$lang.business_license_of_a_corporation_tip" v-model="formData.company_organ_code"></el-input>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 2 == formData.type" :label='$lang.name_author + "："' prop="auth_real_name">
      <el-input style="width: 250px" size="small" :placeholder="$lang.auth_real_name_tip" v-model="formData.auth_real_name"></el-input>
    </el-form-item>
    <el-form-item v-if="formData.type" :label='$lang.certificate_number + "："' prop="idcard">
      <el-input style="width: 250px" size="small" :placeholder="$lang.certificate_number_tip" v-model="formData.idcard"></el-input>
    </el-form-item>
    <el-form-item v-if="formData.type" :label='$lang.front_of_ID_card + "："'>
      <el-upload class="upload-demo" :data='{   key: "img_one" }' :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess" accept=".jpg,.gif,.jpeg,.png">
        <el-button size="small" type="primary">{{ $lang.upload_files }}</el-button>
        <div class="el-upload__tip" slot="tip">{{ $lang.allow_suffixes }}</div>
      </el-upload>
      <img v-if='tempUrl["img_one"]' class="img-size" :src='tempUrl["img_one"]'>
    </el-form-item>
    <el-form-item v-if="formData.type" :label='$lang.back_of_ID_card + "："'>
      <el-upload class="upload-demo" :data='{   key: "img_two" }' :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess" accept=".jpg,.gif,.jpeg,.png">
        <el-button size="small" type="primary">{{ $lang.upload_files }}</el-button>
        <div class="el-upload__tip" slot="tip">{{ $lang.allow_suffixes }}</div>
      </el-upload>
      <img v-if='tempUrl["img_two"]' class="img-size" :src='tempUrl["img_two"]'>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 2 == formData.type" :label='$lang.business_license + "："'>
      <el-upload class="upload-demo" :data='{   key: "img_three" }' :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess" accept=".jpg,.gif,.jpeg,.png">
        <el-button size="small" type="primary">{{ $lang.upload_files }}</el-button>
        <div class="el-upload__tip" slot="tip">{{ $lang.allow_suffixes }}</div>
      </el-upload>
      <img v-if='tempUrl["img_three"]' class="img-size" :src='tempUrl["img_three"]'>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 2 == formData.type &amp;&amp; 1 == config.certifi_business_is_author" :label='$lang.certificate_of_authorization + "："'>
      <el-upload class="upload-demo" :data='{   key: "img_four" }' :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess" accept=".jpg,.gif,.jpeg,.png">
        <el-button size="small" type="primary">{{ $lang.upload_files }}</el-button>
        <div class="el-upload__tip" slot="tip">{{ $lang.allow_suffixes }}</div>
      </el-upload>
      <img v-if='tempUrl["img_four"]' class="img-size" :src='tempUrl["img_four"]'>
    </el-form-item>
    <el-form-item v-if="formData.type &amp;&amp; 2 == formData.type &amp;&amp; 1 == config.certifi_business_is_author">
      <span v-if="config.certifi_business_author_path">&#32;{{ tempTemplate }}&#32;</span>
      <el-button :disabled="!config.certifi_business_author_path" size="small" type="primary" @click="downloadAuth">{{ $lang.download_authorization_template }}</el-button>
    </el-form-item>
    <el-form-item v-if="formData.type" :label='$lang.authentication_status + "："' prop="status">
      <el-select style="width: 250px" size="small" :placeholder="$lang.authentication_status_tip" v-model="formData.status">
        <el-option v-for="t in autStatus" :key="t.value" :label="t.label" :value="t.value"></el-option>
      </el-select>
    </el-form-item>
  </el-form>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submit">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="back">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="reset">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module c663 in js/AddRecords~31ecd969.14b4820b.js:1:1016
export default function (t, a, e) {
  "use strict";

  e.r(a);
  var l = __adminRender0,
    o = __adminStaticRenderFns0,
    i = (e("4de4"), e("ac1f"), e("1276"), e("78e3")),
    r = {
      data: function () {
        return {
          tempTemplate: "",
          tempIndex: 1,
          uid: this.$route.query.uid || "",
          uploadAction: this.$baseUrl + "/uploadCertificate",
          btnLoading: !1,
          autTypes: [{
            label: this.$lang.person_certified,
            value: 1
          }, {
            label: this.$lang.enterprise_certified,
            value: 2
          }],
          company: [],
          person: [],
          config: {},
          customer: [],
          autMethods: [],
          autStatus: [{
            label: this.$lang.have_real_name,
            value: 1
          }, {
            label: this.$lang.no_real_name,
            value: 2
          }],
          formData: {
            uid: this.$route.query.uid || "",
            type: void 0,
            certifi_type: void 0,
            cardType: "居民身份证",
            auth_real_name: "",
            auth_card_type: 1,
            idcard: "",
            img_one: "",
            img_two: "",
            status: void 0,
            company_name: "",
            company_organ_code: "",
            img_three: "",
            img_four: ""
          },
          tempUrl: {},
          rules: {}
        };
      },
      created: function () {},
      mounted: function () {
        this.getData();
      },
      watch: {
        "formData.type": function (t) {
          1 == t ? this.autMethods = this.person : 2 == t && (this.autMethods = this.company);
        },
        "formData.certifi_type": function (t) {
          if (t) {
            var a = this.autMethods.filter(function (a) {
              return a.value == t;
            });
            this.customer = a[0] ? a[0].custom_fields : [];
          }
        }
      },
      methods: {
        downloadAuth: function () {
          location.href = this.$baseUrl.replace(/\/+$/, "") + "/config_certifi/authorDown";
        },
        inputChange: function () {
          this.tempIndex++;
        },
        changeType: function () {
          this.formData.certifi_type = void 0;
        },
        beforeUpload: function (t) {},
        uploadSuccess: function (t, a, e) {
          200 === t.data.status ? (this.formData[t.key] = t.data.savename, this.tempUrl[t.key] = t.path, this.$forceUpdate()) : this.$message.error(t.msg);
        },
        getData: function () {
          var t = this;
          Object(i["c"])({
            uid: this.uid
          }).then(function (a) {
            if (200 === a.data.status && (t.company = a.data.data.company || [], t.config = a.data.data.config || {}, t.person = a.data.data.person || [], t.tempTemplate = a.data.data.config.certifi_business_author_path ? a.data.data.config.certifi_business_author_path.split("^")[1] : "", a.data.data.log)) for (var e in t.formData.type = a.data.data.log.type, t.formData.certifi_type = a.data.data.log.certifi_type, t.formData.auth_real_name = a.data.data.log.certifi_name, t.formData.idcard = a.data.data.log.idcard, t.formData.status = a.data.data.log.status, t.formData.company_name = a.data.data.log.company_name, t.formData.company_organ_code = a.data.data.log.company_organ_code, t.tempUrl["img_three"] = a.data.data.log.pic && a.data.data.log.pic[2] ? "http://" + a.data.data.log.pic[2] : "", t.tempUrl["img_four"] = a.data.data.log.pic && a.data.data.log.pic[3] ? "http://" + a.data.data.log.pic[3] : "", t.formData.img_three = a.data.data.log.pic && a.data.data.log.pic[2] ? a.data.data.log.pic[2].split("/")[a.data.data.log.pic[2].split("/").length - 1] : "", t.formData.img_four = a.data.data.log.pic && a.data.data.log.pic[3] ? a.data.data.log.pic[3].split("/")[a.data.data.log.pic[3].split("/").length - 1] : "", t.tempUrl["img_one"] = a.data.data.log.pic && a.data.data.log.pic[0] ? "http://" + a.data.data.log.pic[0] : "", t.tempUrl["img_two"] = a.data.data.log.pic && a.data.data.log.pic[1] ? "http://" + a.data.data.log.pic[1] : "", t.formData.img_one = a.data.data.log.pic && a.data.data.log.pic[0] ? a.data.data.log.pic[0].split("/")[a.data.data.log.pic[0].split("/").length - 1] : "", t.formData.img_two = a.data.data.log.pic && a.data.data.log.pic[1] ? a.data.data.log.pic[1].split("/")[a.data.data.log.pic[1].split("/").length - 1] : "", a.data.data.log.custom_fields_log_arr) t.formData[e] = a.data.data.log.custom_fields_log_arr[e].val;
          });
        },
        submit: function () {
          var t = this;
          this.$refs["form"].validate(function (a) {
            a && Object(i["a"])(t.formData).then(function (a) {
              200 === a.data.status ? (t.$message.success(a.data.msg), t.getData()) : t.$message.error(a.data.msg);
            });
          });
        },
        back: function () {
          this.$router.back();
        },
        reset: function () {
          this.tempUrl = {}, this.tempTemplate = "", this.formData = {
            uid: this.$route.query.uid || "",
            type: void 0,
            certifi_type: void 0,
            cardType: "居民身份证",
            auth_real_name: "",
            auth_card_type: 1,
            idcard: "",
            img_one: "",
            img_two: "",
            status: void 0,
            company_name: "",
            company_organ_code: "",
            img_three: "",
            img_four: ""
          };
        }
      }
    },
    s = r,
    n = (e("9336"), e("2877")),
    p = Object(n["a"])(s, l, o, !1, null, "10120036", null);
  a["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-10120036">
.overflowX {
  max-height: 70vh;
  overflow-x: hidden;
  padding-bottom: 60px;
}
.img-size {
  width: 100px;
  height: 50px;
}
</style>
