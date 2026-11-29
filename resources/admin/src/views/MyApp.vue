<script>
// Baseline module 5fe8 in js/myApp~31ecd969.80fca82a.js:1:1269
// Render 0 provenance: Vue compiler rejected template: duplicate attribute: v-if
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = function () {
      var t = this,
        e = t.$createElement,
        n = t._self._c || e;
      return n("div", {
        staticClass: "app-list"
      }, [n("div", {
        staticClass: "my_app_tabs",
        class: {
          tabs_active: t.myappPage
        },
        on: {
          click: function (e) {
            return t.changeTabs(1);
          }
        }
      }, [n("span", {
        class: {
          tabsText_active: t.myappPage
        }
      }, [t._v("我的应用")])]), n("div", {
        staticClass: "my_favorites",
        class: {
          tabs_active: !t.myappPage
        },
        on: {
          click: function (e) {
            return t.changeTabs(2);
          }
        }
      }, [n("span", {
        class: {
          tabsText_active: !t.myappPage
        }
      }, [t._v("我的收藏")])]), t.myappPage ? t._l(t.topBtn, function (e) {
        return n("div", {
          key: e.value,
          staticClass: "status_btn",
          class: {
            btnactive: t.btnActive === e.value
          },
          on: {
            click: function (a) {
              return t.changeStatus(e.value);
            }
          }
        }, [t._v(t._s(e.label) + " ")]);
      }) : t._e(), t.pageLoading ? n("Loading") : t._e(), t.myAppPageData.length || t.pageLoading ? t._e() : n("div", {
        staticClass: "empty",
        staticStyle: {
          width: "100%",
          height: "100%",
          display: "flex",
          "align-items": "center",
          "justify-content": "center",
          "flex-direction": "column"
        }
      }, [n("img", {
        attrs: {
          src: a("24ec"),
          alt: ""
        }
      }), t.myappPage && 1 === t.btnActive ? n("span", {
        staticClass: "mt-10 fz-14"
      }, [t._v("暂无已安装应用")]) : t.myappPage && 2 === t.btnActive ? n("span", {
        staticClass: "mt-10 fz-14"
      }, [t._v("暂无可安装应用")]) : t.myappPage && 3 === t.btnActive ? n("span", {
        staticClass: "mt-10 fz-14"
      }, [t._v("暂无待更新应用")]) : t.myappPage ? t._e() : n("span", {
        staticClass: "mt-10 fz-14"
      }, [t._v("暂无收藏")])]), n("div", {
        staticClass: "app_main"
      }, [t._l(t.myAppPageData, function (e, a) {
        return [n("div", {
          key: a,
          staticClass: "app_item ",
          on: {
            click: function (a) {
              return t.goInner(e);
            }
          }
        }, [n("div", {
          staticClass: "app_item_wrapper"
        }, [n("div", {
          staticClass: "app_item_left"
        }, [n("el-image", {
          staticClass: "cursor-pointer",
          style: {
            width: "54px",
            height: "54px"
          },
          attrs: {
            src: e.icon[0],
            fit: "contain"
          }
        }, [n("div", {
          staticClass: "flexc fz-12 color-999 w-100 h-100",
          staticStyle: {
            color: "#999"
          },
          attrs: {
            slot: "placeholder"
          },
          slot: "placeholder"
        }, [t._v("加载中...")]), n("div", {
          staticClass: "flexc fz-12 color-999 w-100 h-100",
          staticStyle: {
            color: "#999"
          },
          attrs: {
            slot: "error"
          },
          slot: "error"
        }, [t._v("加载中...")])])], 1), n("div", {
          staticClass: "app_item_center"
        }, [n("span", {
          staticClass: "app_item_name"
        }, [t._v(t._s(e.name))]), n("span", [n("el-rate", {
          attrs: {
            disabled: "",
            "void-icon-class": "el-icon-star-on",
            colors: ["#ffa000", "#ffa000", "#ffa000"],
            "void-color": "#e6e8f0",
            "disabled-void-color": "#e6e8f0"
          },
          model: {
            value: e.app_score,
            callback: function (a) {
              t.$set(e, "app_score", a);
            },
            expression: "item.app_score"
          }
        })], 1)]), n("div", {
          staticClass: "app_item_right"
        }, [t.myappPage ? t.myappPage && 1 === e.status ? n("span", {
          staticClass: "install"
        }, [t._v("未安装")]) : t.myappPage && 3 === e.status ? n("span", {
          staticClass: "install"
        }, [t._v("待更新")]) : !t.myappPage || 2 !== e.status && 3 !== e.status ? t._e() : n("span", {
          staticClass: "install"
        }, [t._v("已安装")]) : n("el-popconfirm", {
          attrs: {
            "confirm-button-text": "好的",
            "cancel-button-text": "不用了",
            icon: "el-icon-info",
            "icon-color": "red",
            title: "确认取消收藏吗"
          },
          on: {
            onConfirm: function (a) {
              return t.changeCollection(e);
            }
          }
        }, [n("span", {
          staticClass: "collection",
          style: {
            color: !0 === e.favorite ? "#e64a19" : "#999"
          },
          attrs: {
            slot: "reference"
          },
          slot: "reference"
        }, [n("i", {
          staticClass: "iconfont icon-aixin"
        }), t._v("+收藏")])])], 1)]), n("div", {
          staticClass: "app_item_text"
        }, [t._v(" " + t._s(e.info) + " ")])])];
      })], 2)], 2);
    },
    r = [],
    s = (a("4de4"), a("96cf"), a("1da1")),
    i = a("0b91"),
    c = a("7ac2"),
    o = a("7ce2"),
    l = a.n(o),
    p = {
      components: {
        Loading: c["a"]
      },
      data: function () {
        return {
          pageLoading: !1,
          myAppPageData: [],
          allData: [],
          topBtn: [{
            label: "已安装",
            value: 1
          }, {
            label: "未安装",
            value: 2
          }, {
            label: "待更新",
            value: 3
          }],
          myappPage: !0,
          btnActive: 1
        };
      },
      created: function () {
        this.myappPage = "myCollection" !== this.$route.query.type, this.myappPage ? this.myApps() : this.favorite();
      },
      mounted: function () {},
      methods: {
        goInner: function (t) {
          var e;
          e = this.myappPage ? t.pid : t.id, this.$router.push({
            name: "appInner",
            query: {
              id: e
            }
          });
        },
        changeCollection: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["a"])(t.id);
                case 2:
                  if (n = a.sent, r = n.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), a.abrupt("return");
                case 7:
                  e.$message.success(r.msg), e.favorite();
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        myApps: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.pageLoading = !0, t.myAppPageData = [], e.next = 4, Object(i["f"])();
                case 4:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(n.msg), e.abrupt("return");
                case 9:
                  t.allData = n.data, t.pageLoading = !1, 1 === t.btnActive ? t.myAppPageData = n.data.filter(function (t) {
                    return 2 === t.status || 3 === t.status;
                  }) : 2 === t.btnActive ? t.myAppPageData = n.data.filter(function (t) {
                    return 1 === t.status;
                  }) : 3 === t.btnActive && (t.myAppPageData = n.data.filter(function (t) {
                    return 3 === t.status;
                  }));
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        favorite: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, r, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.pageLoading = !0, t.myAppPageData = [], e.next = 4, Object(i["b"])();
                case 4:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(n.msg), e.abrupt("return");
                case 9:
                  for (r = 0; r < n.data.products.length; r++) s = n.data.products[r], s.favorite = !0;
                  t.pageLoading = !1, t.myAppPageData = n.data.products;
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        changeStatus: function (t) {
          this.btnActive = t, 1 === t ? this.myAppPageData = this.allData.filter(function (t) {
            return 2 === t.status || 3 === t.status;
          }) : 2 === t ? this.myAppPageData = this.allData.filter(function (t) {
            return 1 === t.status;
          }) : 3 === t && (this.myAppPageData = this.allData.filter(function (t) {
            return 3 === t.status;
          }));
        },
        changeTabs: function (t) {
          2 === t ? (this.$router.push({
            query: l()(this.$route.query, {
              type: "myCollection"
            })
          }).catch(function () {}), this.favorite()) : (this.$router.push({
            query: l()({})
          }).catch(function () {}), this.myApps()), this.myappPage = 1 === t;
        }
      },
      computed: {},
      watch: {}
    },
    u = p,
    f = (a("0aba"), a("2877")),
    m = Object(f["a"])(u, n, r, !1, null, "ad5ddace", null);
  e["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-ad5ddace">
::v-deep,:after,:before {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.app-list {
  position: relative;
  padding: 25px 40px;
  margin: 31px 60px;
  background-color: #fff;
  border-radius: 0 15px 15px 15px;
  min-height: calc(100vh - 190px);
}
.app-list .my_app_tabs,.app-list .my_favorites {
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  cursor: pointer;
  position: absolute;
  left: -40px;
  top: 0;
  background-color: #ced1e2;
  color: #666;
  border-radius: 4px 0 0 4px;
  width: 40px;
  height: 100px;
}
.app-list .my_app_tabs span,.app-list .my_favorites span {
  font-size: 12px;
  width: 12px;
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  padding-bottom: 5px;
}
.app-list .my_favorites {
  top: 110px;
}
.app-list .tabs_active {
  background-color: #fff;
  color: #333;
}
.app-list .tabsText_active {
  -webkit-box-shadow: 0 2px #2f54ea;
  box-shadow: 0 2px #2f54ea;
}
.app-list .list_title {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  font-size: 14px;
  margin-bottom: 27px;
}
.app-list .see_more_btn {
  color: #2f54ea;
  border: 1px solid #2f54ea;
}
.app-list .app_main {
  display: grid;
  grid-template-columns: repeat(4,minmax(335px,1fr));
  grid-gap: 20px 30px;
}
.app-list .status_btn {
  width: 80px;
  height: 26px;
  background-color: #f5f4f7;
  border-radius: 4px;
  color: #2f54ea;
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  cursor: pointer;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  font-size: 12px;
  margin-bottom: 34px;
  margin-right: 10px;
  -webkit-transition: all .2s;
  transition: all .2s;
}
.app-list .btnactive,.app-list .status_btn:hover {
  background-color: #2f54ea;
  color: #fff;
}
.app-list .app_item {
  background-color: #f3f6f9;
  border-radius: 15px;
  padding: 22px 30px;
  min-height: 150px;
  -webkit-transition: all .2s;
  transition: all .2s;
  cursor: pointer;
}
.app-list .app_item:hover {
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
}
.app-list .app_item:hover .install {
  color: #fff !important;
  background-color: #2f54ea;
}
.app-list .app_item .app_item_wrapper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.app-list .app_item .app_item_text {
  margin-top: 11px;
  font-size: 12px;
  color: #999;
  height: 40px;
  line-height: 20px;
  overflow-y: auto;
}
.app-list .app_item .app_item_left,.app-list .app_item .app_item_right {
  height: 66px;
  width: 66px;
  font-size: 12px;
  font-weight: 700;
}
.app-list .app_item .app_item_left .iconfont,.app-list .app_item .app_item_right .iconfont {
  font-size: 12px;
  margin-right: 2px;
}
.app-list .app_item .app_item_left .collection,.app-list .app_item .app_item_right .collection {
  cursor: pointer;
}
.app-list .app_item .app_item_left .install,.app-list .app_item .app_item_right .install {
  padding: 2px 12px;
  border: 1px solid #2f54ea;
  border-radius: 10px;
  color: #2f54ea;
}
.app-list .app_item .app_item_right {
  min-width: -webkit-max-content;
  min-width: -moz-max-content;
  min-width: max-content;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: start;
  -ms-flex-pack: start;
  justify-content: flex-start;
  -webkit-box-align: end;
  -ms-flex-align: end;
  align-items: flex-end;
  padding-top: 10px;
}
.app-list .app_item .app_item_left {
  -webkit-box-shadow: 0 4px 9px 1px #cdd7e3;
  box-shadow: 0 4px 9px 1px #cdd7e3;
  border-radius: 15px;
  margin-right: 20px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  padding: 6px;
}
.app-list .app_item .app_item_center {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -ms-flex-pack: distribute;
  justify-content: space-around;
  min-width: 126px;
  height: 66px;
}
.app-list .app_item .app_item_center .app_item_name {
  -webkit-transition: all .3s;
  transition: all .3s;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}
@media screen and (max-width:1640px) {
  .app_main {
    grid-template-columns: repeat(3,minmax(335px,1fr)) !important;
  }
}
@media screen and (max-width:1272px) {
  .app_main {
    grid-template-columns: repeat(2,minmax(335px,1fr)) !important;
  }
}
@media screen and (max-width:905px) {
  .app-list {
    margin: 0 !important;
    padding: 20px 15px !important;
  }
  .app_item {
    padding: 20px 20px !important;
  }
}
@media screen and (max-width:755px) {
  .app_main {
    grid-template-columns: repeat(1,minmax(335px,1fr)) !important;
  }
}
</style>
