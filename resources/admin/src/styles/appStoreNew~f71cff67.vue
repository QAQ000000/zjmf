<style scoped data-scope="data-v-9002cd48">
.login_tabs {
  position: relative;
  display: inline-block;
  font-size: 12px;
  color: #999;
}
.login_tabs:first-child {
  color: #2f54ea;
}
.login_tabs:last-child {
  cursor: pointer;
}
.login_tabs:last-child:before {
  content: "";
  display: block;
  width: 1px;
  height: 10px;
  position: absolute;
  top: 50%;
  left: 0;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  background-color: #999;
}
::v-deep .el-dialog__header {
  background-color: #f5f4f7;
  border-bottom: 1px solid #ebeef6;
  padding: 0 22px;
  height: 50px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
::v-deep .el-dialog__title {
  font-size: 14px;
  text-indent: 11px;
  position: relative;
}
::v-deep .el-dialog__title:before {
  content: "";
  display: block;
  width: 2px;
  height: 14px;
  background-color: #2f54ea;
  position: absolute;
  left: 0;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
}
::v-deep .el-dialog__headerbtn {
  display: none;
}
::v-deep .el-dialog__body {
  padding: 40px 20px 36px 36px;
}
::v-deep .el-button {
  padding: 8px 26px;
}
</style>

<style scoped data-scope="data-v-1dc491a9">
.app_title {
  position: -webkit-sticky;
  position: sticky;
  top: 0;
  position: relative;
  height: 60px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  padding: 0 60px;
}
.app_title::v-deep .el-menu-item {
  height: 51px;
}
.app_title::v-deep .el-menu--horizontal.el-menu {
  height: 100%;
}
.app_title::v-deep .el-menu-item {
  padding-left: 11px;
  padding-right: 11px;
  margin-right: 25px;
}
.app_title .app_title_text {
  cursor: pointer;
  margin: 0 20px;
}
.app_title .app_title_input {
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  margin-right: 18px;
  width: 240px;
  height: 30px;
  background-color: #f5f4f7;
  border-radius: 15px;
  padding-left: 10px;
}
.app_title .app_title_input::v-deep .el-input__inner {
  border: none;
  background-color: transparent;
}
.app_title .app_title_input::v-deep .el-input--mini .el-input__inner {
  height: 30px;
  line-height: 30px;
}
.app_title .app_title_input::v-deep .el-input__prefix {
  font-size: 20px;
}
.app_title .app_title_input::v-deep .el-input__prefix i {
  margin-top: 1px;
}
.app_title .app_title_input::v-deep .el-input__prefix i:before {
  color: hsla(0,0%,60%,.5);
}
.app_title .app_title_select {
  margin-right: 39px;
}
.app_title .app_title_select::v-deep .el-input--small .el-input__inner {
  height: 30px;
  line-height: 30px;
}
.app_title .app_myapp {
  position: absolute;
  top: 50%;
  right: 59px;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  color: #2f54ea;
  line-height: 2.5;
  cursor: pointer;
  padding: 0 11px;
}
.app_title .app_myapp .app_myapp_text,.app_title .app_myapp {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
.app_title .app_myapp .app_myapp_text {
  font-size: 14px;
  margin: 0 9px;
  vertical-align: text-top;
  height: 26px;
}
.app_title .app_myapp .user-logo {
  width: 26px;
  height: 26px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  color: #fff;
  border-radius: 50%;
  -webkit-box-shadow: 0 4px 13px 1px rgba(1,24,167,.1);
  box-shadow: 0 4px 13px 1px rgba(1,24,167,.1);
}
.app_title .app_myapp .iconfont {
  color: #2f54ea;
}
.app_title .app_myapp .dropWrapper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.app_title .myapp_active {
  -webkit-box-shadow: 0 2px #2f54ea;
  box-shadow: 0 2px #2f54ea;
}
::v-deep,:after,:before {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.fade-transform-enter-active,.fade-transform-leave-active {
  -webkit-transition: all .1s;
  transition: all .1s;
}
.fade-transform-enter {
  opacity: 0;
  -webkit-transform: translateX(-30px);
  transform: translateX(-30px);
}
.fade-transform-leave-to {
  opacity: 0;
  -webkit-transform: translateX(30px);
  transform: translateX(30px);
}
@media screen and (max-width:1035px) {
  .app_title {
    padding: 0 10px;
  }
}
@media screen and (max-width:600px) {
  .app_title_icon,.app_title_text {
    display: none;
  }
  .app_myapp {
    right: 0 !important;
  }
  ::v-deep .el-menu-item {
    margin-right: 0 !important;
  }
}
</style>
