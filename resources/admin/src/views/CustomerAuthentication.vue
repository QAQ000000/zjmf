<template>
<div>
  <h5 style="margin-top: 0">{{ $lang.information_record_by_customer }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <div class="search-box">
    <div>
      <el-input :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" @keyup.enter.native="getData" v-model="search.keywords"></el-input>
      <el-button style="margin-left: 10px" size="small" type="primary" icon="el-icon-search" :loading="btnLoading" @click="searchClick">{{ $lang.search }}&#32;</el-button>
    </div>
    <div>
      <span class="self-label">{{ $lang.state_screen }}：</span>
      <el-select class="mb-20" size="small" clearable="" :placeholder="$lang.please_choose" @change="getData" v-model="search.status">
        <el-option :value="1" :label="$lang.certified"></el-option>
        <el-option :value="2" :label="$lang.not_pass"></el-option>
        <el-option :value="3" :label="$lang.to_audit"></el-option>
        <el-option :value="4" :label="$lang.submitted_information"></el-option>
      </el-select>
    </div>
  </div>
  <el-table style="width: 100%" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="80"></el-table-column>
    <el-table-column prop="username" :label="$lang.name">
      <template slot-scope="e">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: e.row.uid   } }'>
          <el-link @click="goToView(e.row)">{{ e.row.username }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="certifi_name" :label="$lang.authenticat_real_name" width="150">
      <template slot-scope="{ row: n }">
        <span style="color: #2F54EA; cursor: pointer" @click="showCertifyModal(n)">{{ n.certifi_name }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="idcard" :label="$lang.ID_card_number" width="160" align="center">
      <template slot-scope="{ row: n }">
        <span>{{ n.idcard }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="certype" :label="$lang.authentication" width="140" align="center"></el-table-column>
    <el-table-column prop="type" :label="$lang.authentication_type" width="100" align="center">
      <template slot-scope="e">
        <span v-if="1 === e.row.type">{{ $lang.person_certified }}</span>
        <span v-if="2 === e.row.type">{{ $lang.enterprise_certified }}</span>
        <span v-if="3 === e.row.type">{{ $lang.individual_transfer_to_enterprise }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="status" :label="$lang.status_cause">
      <template slot-scope="e">
        <span v-if="1 === e.row.status">
          <i class="el-icon-circle-check yes-icon"></i>
        </span>
        <span v-if="2 === e.row.status"><i class="el-icon-circle-close no-icon2"></i>&#32;{{ e.row.error }}&#32;</span>
        <span v-if="3 === e.row.status">{{ $lang.to_audit }}</span>
        <span v-if="4 === e.row.status">{{ $lang.submitted_information }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.submit_time" width="135" align="center">
      <template slot-scope="e">
        <span>{{ 0 === e.row.create_time ? "-" : $moment(1e3 * e.row.create_time).format("YYYY-MM-DD HH:mm") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="240">
      <template slot-scope="e">
        <el-button class="span-success" size="small" type="text" icon="el-icon-view" @click="showCertifyModal(e.row)">{{ $lang.to_view }}</el-button>
        <el-button class="span-blue" size="small" type="text" @click="showHistoryModal(e.row)">{{ $lang.history }}</el-button>
        <el-button v-if="!(2 !== e.row.status &amp;&amp; 3 !== e.row.status &amp;&amp; 4 !== e.row.status || !e.row.is_newest)" class="ml-8 span-success" size="small" type="text" icon="el-icon-check" @click="operating(e.row, 1)">{{ $lang.pass }}&#32;</el-button>
        <el-button v-if="!(1 !== e.row.status &amp;&amp; 3 !== e.row.status &amp;&amp; 4 !== e.row.status || !e.row.is_newest)" class="ml-8 span-danger" size="small" type="text" icon="el-icon-close" @click="turndown(e.row, 2)">&#32;{{ $lang.reject }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog class="cerifyDialog" :title="1 == row.type ? $lang.person_certified : 2 == row.type ? $lang.enterprise_certified : $lang.individual_transfer_to_enterprise" :visible="showDialog" width="60%" @update:visible="showDialog = $event">
    <el-form ref="form" label-width="120px">
      <el-form-item :label='$lang.name + "："'>
        <span>{{ row.username }}</span>
      </el-form-item>
      <el-form-item :label='$lang.authentication + "："'>
        <span>{{ row.certype ? row.certype : "-" }}</span>
      </el-form-item>
      <div v-for="(e, n) in row.custom_fields_log_arr" :key="n">
        <el-form-item v-if='"text" === e.type' :label='e.title + "："'>
          <span>{{ e.val }}</span>
        </el-form-item>
        <el-form-item v-if='"file" === e.type' :label='e.title + "："'>
          <div class="dis-flex">
            <div class="img-wrap">
              <img :src="e.val">
              <div class="img-mask">
                <p class="img-btns">
                  <span @click="showCustomImgModal(e.val)"><i class="el-icon-view"></i>&#32;{{ $lang.to_view }}&#32;</span>
                  <span @click="downloadCustomImgModal(e.val)"><i class="el-icon-download"></i>&#32;{{ $lang.download }}&#32;</span>
                </p>
              </div>
            </div>
          </div>
        </el-form-item>
      </div>
      <el-form-item v-if="2 == row.type || 3 == row.type" :label='$lang.enterprise_name + "："'>
        <span>{{ row.company_name }}</span>
      </el-form-item>
      <el-form-item v-if="2 == row.type || 3 == row.type" :label="$lang.enterprise_business_license">
        <span>{{ row.company_organ_code }}</span>
      </el-form-item>
      <el-form-item :label='$lang.real_user_name + "："'>
        <span>{{ row.certifi_name }}</span>
      </el-form-item>
      <el-form-item :label='$lang.document_type + "："'>
        <span>{{ $lang.resident_identity_card }}</span>
      </el-form-item>
      <el-form-item :label='$lang.ID_card_type + "："'>
        <span>{{ 1 === row.card_type ? $lang.mainland : $lang.the_mainland }}</span>
      </el-form-item>
      <el-form-item :label='$lang.certificate_number + "："'>
        <span>{{ row.idcard }}</span>
      </el-form-item>
      <el-form-item :label='$lang.file_name + "："'>
        <div v-if="row.pic &amp;&amp; row.pic.length &gt; 0" class="dis-flex">
          <div v-for="(e, n) in row.pic" :key="n">
            <div v-if="e" class="img-wrap">
              <img :src='"http://" + e'>
              <div class="img-mask">
                <p class="img-btns">
                  <span @click="showImgModal(e)"><i class="el-icon-view"></i>&#32;{{ $lang.to_view }}&#32;</span>
                  <span @click="downloadImgModal(n)"><i class="el-icon-download"></i>&#32;{{ $lang.download }}&#32;</span>
                </p>
                <p v-if="0 == n" class="type-name">{{ $lang.front_personal_identity_card }}</p>
                <p v-if="1 == n" class="type-name">{{ $lang.reverse_side_personal_identity_card }}</p>
                <p v-if="2 == n" class="type-name">{{ $lang.enterprise }}</p>
                <p v-if="3 == n" class="type-name">{{ $lang.certificate_of_authorization }}</p>
              </div>
            </div>
          </div>
        </div>
        <div v-else> - </div>
      </el-form-item>
      <el-form-item :label='$lang.other_info + "："'>
        <template v-if="0 != notes.length">
          <div v-for="e in notes" :key="e">
            <span>{{ e }}</span>
          </div>
        </template>
        <span v-else>-</span>
      </el-form-item>
    </el-form>
  </el-dialog>
  <el-dialog :title='$lang.history + "(" + username + ")"' :visible="showHistoryDialog" width="60%" @update:visible="showHistoryDialog = $event">
    <div v-loading="historyLoading">
      <el-table style="width: 100%" :data="historyData" border="" height="400">
        <el-table-column prop="certifi_name" :label="$lang.authenticat_real_name"></el-table-column>
        <el-table-column prop="idcard" :label="$lang.ID_card_number" width="160"></el-table-column>
        <el-table-column prop="certype" :label="$lang.authentication"></el-table-column>
        <el-table-column prop="type" :label="$lang.authentication_type" width="100" align="center">
          <template slot-scope="e">
            <span v-if="1 === e.row.type">{{ $lang.person_certified }}</span>
            <span v-if="2 === e.row.type">{{ $lang.enterprise_certified }}</span>
            <span v-if="3 === e.row.type">{{ $lang.individual_transfer_to_enterprise }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="status" :label="$lang.status_cause">
          <template slot-scope="e">
            <span v-if="1 === e.row.status">
              <i class="el-icon-circle-check yes-icon"></i>
            </span>
            <span v-if="2 === e.row.status"><i class="el-icon-circle-close no-icon"></i>&#32;{{ e.row.error }}&#32;</span>
            <span v-if="3 === e.row.status">{{ $lang.to_audit }}</span>
            <span v-if="4 === e.row.status">{{ $lang.submitted_information }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="create_time" :label="$lang.submit_time">
          <template slot-scope="e">
            <span>{{ 0 === e.row.create_time ? "-" : $moment(1e3 * e.row.create_time).format("YYYY-MM-DD HH:mm") }}</span>
          </template>
        </el-table-column>
      </el-table>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 44d25 in js/CustomerAuthentication~31ecd969.ab4f412f.js:1:203
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("99af"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("78e3"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.name_authentication
      },
      data: function () {
        return {
          username: "",
          showHistoryDialog: !1,
          historyLoading: !1,
          historyData: [],
          btnLoading: !1,
          row: {},
          showDialog: !1,
          tableLoading: !1,
          tableData: [],
          total: 0,
          flag: 0,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            status: void 0,
            keywords: ""
          },
          notes: []
        };
      },
      methods: {
        showHistoryModal: function (t) {
          var e = this;
          this.username = t.username, this.showHistoryDialog = !0, this.historyLoading = !0;
          var a = {
            id: t.id
          };
          Object(i["b"])(a).then(function (t) {
            200 === t.data.status && (e.historyData = t.data.data.list), e.historyLoading = !1;
          }).catch(function (t) {
            e.historyLoading = !1;
          });
        },
        downloadCustomImgModal: function (t) {
          window.location.href = t;
        },
        showCustomImgModal: function (t) {
          open(t);
        },
        searchClick: function () {
          this.btnLoading = !0, this.getData();
        },
        showCertifyModal: function (t) {
          "" != t.notes ? this.notes = t.notes.split(";") : this.notes = [], this.row = t, this.showDialog = !0;
        },
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/651.html");
        },
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.$urlUpdate(t.search, location.href, t.$route.query), t.tableLoading = !0, e.next = 4, Object(i["d"])(t.search);
                case 4:
                  a = e.sent, n = a.data, t.tableData = n.data.list, t.total = n.data.total, t.tableLoading = !1, t.btnLoading = !1;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        downloadImg: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  1 === t.type && 2 === e ? a.$message.error(a.$lang.personal_certification_not_picture) : 0 === t.pic.length ? a.$message.error(a.$lang.user_not_upload_image) : open("certifi_download?id=".concat(t.id, "&type=").concat(e));
                case 1:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        showImg: function (t, e) {
          1 === t.type && 2 === e ? this.$message.error(this.$lang.personal_certification_not_picture) : 0 === t.pic.length ? this.$message.error(this.$lang.user_not_upload_image) : open("http://" + t.pic[e]);
        },
        showImgModal: function (t) {
          open("http://" + t);
        },
        downloadImgModal: function (t) {
          open("certifi_download?id=".concat(this.row.id, "&type=").concat(t));
        },
        operating: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var r, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  r = {}, r.uid = t.uid, r.type = t.type, r.status = e, r.error = a.$lang.backstage_manual_rejection, s = 1 === e ? a.$lang.pass : a.$lang.reject, a.$confirm("".concat(s).concat(a.$lang.continue_realname_authentication), a.$lang.hint, {
                    confirmButtonText: a.$lang.confirm,
                    cancelButtonText: a.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    Object(i["e"])(r).then(function (t) {
                      200 !== t.data.status ? a.$message.error(t.data.msg) : (a.$message.success("".concat(s).concat(a.$lang.realname_authentication_request)), a.getData());
                    });
                  }).catch(function () {});
                case 7:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        turndown: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  r = {}, r.uid = t.uid, r.type = t.type, r.status = e, r.error = a.$lang.backstage_manual_rejection, a.$prompt(a.$lang.enter_reject, a.$lang.hint, {
                    confirmButtonText: a.$lang.confirm,
                    cancelButtonText: a.$lang.cancel,
                    inputPattern: /^.*[^\s]+.*$/,
                    inputErrorMessage: a.$lang.fill_reject_reason
                  }).then(function (t) {
                    var e = t.value;
                    r.error = e || a.$lang.backstage_manual_rejection, Object(i["e"])(r).then(function (t) {
                      200 !== t.data.status ? a.$message.error(t.data.msg) : (a.$message.success(a.$lang.realname_authentication_reject), a.getData());
                    });
                  }).catch(function () {});
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        goToView: function (t) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: t.uid
            }
          });
        },
        handleSizeChange: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  e.search.limit = t, e.search.page = 1, e.getData();
                case 3:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleCurrentChange: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  e.search.page = t, e.getData();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      },
      created: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (t) for (var e in JSON.parse(t)) this.search[e] = JSON.parse(t)[e];
        this.getData();
      }
    },
    l = o,
    c = (a("59f4"), a("2877")),
    u = Object(c["a"])(l, n, r, !1, null, "526a0697", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-526a0697">
.ml-8 {
  margin-left: 8px;
}
.dis-flex {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -ms-flex-flow: wrap;
  flex-flow: wrap;
}
.img-wrap {
  width: 200px;
  height: 160px;
  position: relative;
  margin-top: 10px;
  margin-right: 10px;
}
.img-wrap:hover .img-mask {
  display: block;
}
.img-wrap img {
  width: 200px;
  height: 160px;
  cursor: pointer;
}
.img-wrap .img-mask {
  position: absolute;
  width: 100%;
  height: 100%;
  top: 0;
  left: 0;
  background: rgba(0,0,0,.5);
  display: none;
}
.img-wrap .img-mask p {
  margin: 0;
  padding: 0;
}
.img-wrap .img-mask .type-name {
  color: #fff;
  position: absolute;
  bottom: 0;
  left: 0;
  text-align: center;
  width: 100%;
  background: rgba(0,0,0,.35);
}
.img-wrap .img-mask .img-btns {
  width: 100%;
  text-align: center;
  margin-top: 60px;
}
.img-wrap .img-mask .img-btns span {
  color: #fff;
  display: inline-block;
  width: 80px;
  text-align: center;
  margin-right: 10px;
  cursor: pointer;
}
.img-wrap .img-mask .img-btns span:hover {
  color: #ccc;
}
.indent2 {
  margin-left: 3px;
  vertical-align: middle;
  font-size: 17px;
}
.self-label {
  font-size: 14px;
  color: #333;
}
.search-box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.cerifyDialog .el-form-item {
  margin-bottom: 0 !important;
}
.span-blue {
  color: #02a7f0;
}
</style>
