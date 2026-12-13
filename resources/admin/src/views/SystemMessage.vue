<template>
<div class="box">
  <h2>{{ $lang.system_upgrade }}</h2>
  <el-form v-loading="formLoading" label-width="auto">
    <el-row :gutter="30">
      <el-col :xs="24">
        <el-card class="versionCard">
          <div class="versionCardTitle">
            <div>{{ $lang.basic_information }}</div>
          </div>
          <div class="versionBody">
            <el-form-item :label="$lang.servers_ip">
              <span>{{ listArray.server_ip }}</span>
            </el-form-item>
            <el-form-item :label="$lang.domain_name">
              <span>{{ listArray.server_name }}</span>
            </el-form-item>
            <el-form-item :label="$lang.system_no">
              <span>{{ listArray.system_token }}</span>
            </el-form-item>
          </div>
        </el-card>
      </el-col>
      <el-col style="margin-top: 20px" :xs="24">
        <el-card class="versionCard">
          <div class="versionCardTitle">
            <div>{{ $lang.version_information }}</div>
          </div>
          <div class="versionBody">
            <el-form-item :label="$lang.latest_version_system">
              <span v-if="dataLoading" class="el-icon-loading"></span>
              <span v-else>
                <el-link v-if='"no_response" === lastVersionCheck' style="line-height: 20px" href="https://bbs.idcsmart.com/thread-615-1-1.html" target="blank">{{ $lang.latest_version_system_hint }}</el-link>
                <span v-else><span class="cursor-pointer mr-10" style="color: #2f54ea" @click="getUpdateContent">{{ $lang.update_content }}</span>{{ lastVersion }}</span>
              </span>
            </el-form-item>
            <el-form-item :label="$lang.current_version_system">
              <span>{{ listArray.install_version }}-{{ listArray.zjmf_system_version_type_last }}</span>
            </el-form-item>
            <el-form-item :label="$lang.in_use_two">
              <div class="radio-div">
                <el-radio label="stable" border="" size="medium" @change="toggleVersion" v-model="listArray.system_version_type">{{ $lang.official_version }}</el-radio>
                <el-radio label="beta" border="" size="medium" @change="toggleVersion" v-model="listArray.system_version_type">{{ $lang.test_version }}</el-radio>
              </div>
            </el-form-item>
            <el-form-item key="upload-button" class="upload-button" label="">
              <el-button v-if="isLastestVersion" size="small" plain="" icon="el-icon-upload" disabled="">&#32;{{ dataLoading ? $lang.checking_updates : $lang.the_latest_version }}</el-button>
              <el-button v-else-if="0 == isDownload" size="small" type="success" icon="el-icon-upload" :loading="updateLoading" :disabled="dataLoading" @click="updateHandleClick">&#32;{{ dataLoading ? $lang.checking_updates : $lang.immediately_update }}</el-button>
              <el-button v-else size="small" type="success" icon="el-icon-upload" :loading="updateLoading" :disabled="dataLoading" @click="goToInstall">&#32;{{ dataLoading ? $lang.checking_updates : $lang.upgrade_immediately }}</el-button>
            </el-form-item>
          </div>
        </el-card>
      </el-col>
    </el-row>
  </el-form>
  <el-dialog :title="$lang.system_update_schedule" :visible="dialogVisible" width="30%" :show-close="false" :close="clearTimer" @update:visible="dialogVisible = $event" @open="getUpdateProgress">
    <el-progress :class='{   "progress-clear": 100 === progress }' :text-inside="true" :stroke-width="26" :percentage="progress"></el-progress>
    <div class="tac mt-10">
      <span>{{ updateDesc }}</span>
    </div>
    <div v-if="100 === progress" class="tac mt-10">
      <el-button size="small" @click="goToInstall">{{ $lang.to_install }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.update_content" :visible="updateContentDialog" width="60%" @update:visible="updateContentDialog = $event">
    <div v-loading="updateModalLoading" style="width: 100%; max-height: 600px; height: -webkit-fill-available; min-height: 200px; overflow-y: auto" :element-loading-text="$lang.Gets_updated_content" element-loading-spinner="el-icon-loading" v-html="$safeHtml(updataContent)"></div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 987c in js/SystemMessage~31ecd969.583e65a9.js:1:2379
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("4160"), a("a15b"), a("a9e3"), a("ac1f"), a("1276"), a("159b");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = a("51bf"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.system_upgrade
      },
      data: function () {
        return {
          listArray: {},
          updateLoading: !1,
          dialogVisible: !1,
          timer: null,
          progress: 0,
          updateDesc: "",
          preWindow: null,
          isLastestVersion: !0,
          updateContentDialog: !1,
          updateModalLoading: !1,
          updataContent: "",
          dataLoading: !0,
          lastVersion: "",
          lastVersionCheck: "",
          isDownload: 0,
          versionType: "",
          formLoading: !1
        };
      },
      methods: {
        async getSystemInfo() {
          this.dataLoading = true;
          const { data } = await Object(o["l"])();
          if (data.status === 200) {
            this.listArray = data.data;
            this.versionType = data.data.system_version_type;
            this.getLastVersion(data.data.install_version);
          }
          this.dataLoading = false;
        },
        async getLastVersion(installedVersion) {
          this.dataLoading = true;
          const { data } = await Object(o["h"])();
          this.dataLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.lastVersion = data.data.last_version;
            this.lastVersionCheck = data.data.last_version_check;
            const installed = Number(installedVersion.split(".").join(""));
            const latest = Number(data.data.last_version.split(".").join(""));
            const isLatest = !(installed < latest);
            this.isLastestVersion = isLatest;
            this.$store.commit("setIsFirstVersion", isLatest);
          }
          this.checkIsDownload();
        },
        async checkIsDownload() {
          try {
            const { data } = await Object(o["g"])();
            this.isDownload = data.data.is_download;
          } catch {
          }
        },
        getUpdateProgress() {
          if (this.timer) clearInterval(this.timer);
          this.dialogVisible = true;
          this.timer = setInterval(async () => {
            const { data } = await Object(o["b"])();
            switch (data.progress) {
              case "30%":
                this.progress = 100;
                this.updateDesc = this.$lang.download_completes;
                this.clearTimer();
                break;
              case "10%":
                this.progress = 10;
                this.updateDesc = this.$lang.being_updated;
                break;
              case "20%":
                this.progress = parseFloat(data.progress_msg.split("%")[0]);
                this.updateDesc = data.msg;
                break;
              default:
                this.$message.error(this.$lang.download_failed);
                this.dialogVisible = false;
                this.clearTimer();
            }
          }, 1e3);
        },
        async updateHandleClick() {
          try {
            this.getUpdateProgress();
            await Object(o["e"])();
          } catch (error) {
            this.$message.error(error.msg);
          }
        },
        goToInstall: function () {
          this.preWindow = this.$router.push({
            name: "systemUpdata",
            params: {
              lastVersion: this.lastVersion
            }
          });
        },
        clearTimer: function () {
          clearInterval(this.timer);
        },
        toggleVersion() {
          const text = "stable" === this.versionType ? this.$lang.upgrade_confirm_msg : this.$lang.upgrade_confirm_msg_two;
          const lines = text.split(/<br\s*\/?>/gi).map(line => this.$createElement("div", [line.trim()]));
          this.$confirm(this.$createElement("div", lines), this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "",
            customClass: "custom-width"
          }).then(async () => {
            const { data } = await Object(o["m"])({
              type: "stable" === this.versionType ? "beta" : "stable"
            });
            if (data.status !== 200) {
              this.listArray.system_version_type = this.versionType;
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getSystemInfo();
            }
          }).catch(() => {
            this.listArray.system_version_type = this.versionType;
          });
        },
        async getUpdateContent() {
          this.updateContentDialog = true;
          if (!this.$valIsNull(this.updataContent)) return;
          this.updateModalLoading = true;
          const { data } = await Object(o["p"])();
          this.updateModalLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.updataContent = data.data;
          }
        },
      },
      async created() {
        await this.getSystemInfo();
      },
      computed: {
        clientWidth: function () {
          return document.body.clientWidth;
        }
      }
    },
    l = i,
    c = (a("aa3a"), a("2877")),
    u = Object(c["a"])(l, r, n, !1, null, "33c86722", null);
  t["default"] = u.exports;
}
</script>
