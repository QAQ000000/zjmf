        changeTest: function () {
          var e = [];
          e = "object" == Object(l["a"])(this.addData.pages[0]) ? this.addData.pages.map(function (e) {
            return e.id;
          }) : this.addData.pages, this.getSeniorConfig(e);
        },
        getSeniorConfig: function (e) {
          var t = this;
          Object(o["i"])({
            pIds: e
          }).then(function (e) {
            200 == e.data.status && (t.addData.templatePage = e.data.data.templatePage, t.addData.orderFucUrl = e.data.data.orderFucUrl);
          });
        },
        switchChange: function () {
          0 == this.zjmf_cw_license_type && (this.$message.error("此功能仅专业版可用"), this.addData.orderFuc = 0);
        },
        dialogClose: function () {
          this.$refs.addForm.resetFields();
        },
        deleteLang: function (e) {
          this.addedLangList = this.addedLangList.filter(function (t) {
            return t.key !== e.key;
          }), this.languageList[e.key] = e.label, this.$forceUpdate();
        },
        changeLang: function () {
          for (var e in this.languageList) if (e === this.language) {
            var t = {
              key: e,
              label: this.languageList[e],
              value: ""
            };
            this.addedLangList.push(t), delete this.languageList[e], this.language = "", this.$forceUpdate();
          }
          this.showLang = !1;
        },
        addLang: function () {
          this.showLang = !this.showLang;
        },
        getLanguage: function (e) {
          var t = this;
          Object(o["j"])().then(function (a) {
            if (200 === !a.data.status) t.$message.error(a.data.msg);else if (t.languageList = a.data.data, t.languageListClone = Object(w["a"])(a.data.data), e) for (var n in e.lang) delete t.languageList[n], t.$forceUpdate();
          });
        },
        changeName: function (e, t) {
          var a = this;
          if (t.is_display) this.$message.warning(this.$lang.feature_is_disabled);else {
            for (var n in this.getLanguage(t), this.editFlag = !0, this.editId = t.id, this.addData.muti = t.muti, this.addedLangList = [], this.dialogVisible = !0, this.addData.type = parseInt(t.nav_type), this.addData.name = t.name, this.addData.icon = t.fa_icon, this.addData.url = t.url, this.addData.tag = t.tag, this.addData.templatePage = t.templatePage, this.addData.senior = Number(t.senior), this.addData.is_custom = t.is_custom ? Number(t.is_custom) : 0, this.$nextTick(function () {
              a.addData.orderFuc = Number(t.orderFuc);
            }), this.addData.orderFucUrl = t.orderFucUrl, this.showLang = !1, t.lang) {
              var r = {
                key: n,
                label: this.trasnLang(n),
                value: t.lang[n]
              };
              this.addedLangList.push(r);
            }
            if (0 === parseInt(t.nav_type) || 3 === parseInt(t.nav_type)) {
              var s = {
                menu_type: this.menuType,
                nav_type: parseInt(t.nav_type)
              };
              Object(o["q"])(s).then(function (e) {
                200 !== e.data.status ? a.$message.error(e.data.msg) : (a.pageData = e.data.data, a.addData.pages = [t.id]);
              });
            }
            if (2 === parseInt(t.nav_type)) {
              var i = t.relid.split(",").map(function (e) {
                  return parseInt(e);
                }),
                l = this.ids.filter(function (e) {
                  return !i.includes(e);
                });
              Object(o["p"])({
                ids: l,
                id: t.id,
                m_id: this.menuId
              }).then(function (e) {
                200 !== e.data.status ? a.$message.error(e.data.msg) : (a.pageData = e.data.data.list, a.addData.pages = t.relid.split(","), a.templatePageList = e.data.data.tplList);
              });
            }
            setTimeout(function () {
              document.getElementById("disInput").disabled = !0;
            }, 50);
          }
        },
        trasnLang: function (e) {
          for (var t in this.languageListClone) if (t == e) return this.languageListClone[t];
        },
        mapTree: function (e) {
          var t = this;
          e.forEach(function (e) {
            if (e.id !== t.editId) e.son && e.son.length > 0 && t.mapTree(e.son);else {
              var a = {};
              switch (t.addData.type) {
                case 0:
                  e.name = t.addData.name, e.fa_icon = t.addData.icon, e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a;
                  break;
                case 1:
                  e.url = t.addData.url, e.tag = t.addData.tag, e.name = t.addData.name, e.fa_icon = t.addData.icon, e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a;
                  break;
                case 2:
                  e.name = t.addData.name, e.fa_icon = t.addData.icon, e.relid = t.addData.pages.map(function (e) {
                    return e.id || e;
                  }).toString(), e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a, e.senior = t.addData.senior, e.is_custom = t.addData.is_custom, e.templatePage = t.addData.templatePage, e.orderFuc = t.addData.orderFuc, e.orderFucUrl = t.addData.orderFucUrl;
                  break;
                case 3:
                  e.name = t.addData.name, e.fa_icon = t.addData.icon, e.muti = t.addData.muti, t.addedLangList.forEach(function (e) {
                    a[e.key] = e.value;
                  }), e.lang = a;
                  break;
                default:
                  break;
              }
            }
          });
        },
        addConfirm: function () {
          var e = this;
          this.$refs.addForm.validate(function (t) {
            if (t) {
              var a = {};
              if (e.addedLangList.forEach(function (e) {
                a[e.key] = e.value;
              }), e.editFlag) e.mapTree(e.treeData), e.saveChange();else if (0 === e.addData.type) {
                var n = {
                  fa_icon: e.addData.icon,
                  id: e.addData.pages[0].id,
                  pid: e.menuId,
                  name: e.addData.name,
                  nav_type: e.addData.type,
                  nav_type_name: e.typeOptions[e.addData.type],
                  order: "0",
                  lang: a,
                  muti: e.addData.muti
                };
                e.treeData.push(n), e.dialogVisible = !1, e.addData = {
                  type: "",
                  url: "",
                  tag: "",
                  pages: [],
                  name: "",
                  icon: "",
                  muti: 0,
                  senior: 0,
                  templatePage: "",
                  orderFuc: 1,
                  orderFucUrl: "",
                  is_custom: 0
                };
              } else if (1 === e.addData.type) {
                var r = {
                  url: e.addData.url,
                  tag: e.addData.tag,
                  name: e.addData.name,
                  menu_id: e.menuId
                };
                e.confirmLoading = !0, Object(o["a"])(r).then(function (t) {
                  if (200 !== t.data.status) e.$message.error(t.data.msg);else {
                    var n = {
                      fa_icon: e.addData.icon,
                      id: t.data.data,
                      pid: e.menuId,
                      name: e.addData.name,
                      nav_type: e.addData.type,
                      nav_type_name: e.typeOptions[e.addData.type],
                      order: "0",
                      lang: a,
                      url: e.addData.url,
                      tag: e.addData.tag,
                      muti: e.addData.muti
                    };
                    e.treeData.push(n), e.dialogVisible = !1, e.addData = {
                      type: "",
                      url: "",
                      tag: "",
                      pages: [],
                      name: "",
                      icon: "",
                      muti: 0,
                      senior: 0,
                      templatePage: "",
                      orderFuc: 1,
                      orderFucUrl: "",
                      is_custom: 0
                    }, e.confirmLoading = !1;
                  }
                });
              } else if (2 === e.addData.type) {
                var s = {
                  name: e.addData.name,
                  menu_id: e.menuId
                };
                e.confirmLoading = !0, Object(o["c"])(s).then(function (t) {
                  if (200 !== t.data.status) e.$message.error(t.data.msg);else {
                    var n,
                      r = {
                        fa_icon: e.addData.icon,
                        pid: e.menuId,
                        name: e.addData.name,
                        nav_type: e.addData.type,
                        nav_type_name: e.typeOptions[e.addData.type],
                        order: "0",
                        id: t.data.data,
                        relid: e.addData.pages.map(function (e) {
                          return e.id;
                        }).toString(),
                        lang: a,
                        muti: e.addData.muti,
                        senior: e.addData.senior,
                        is_custom: e.addData.is_custom,
                        templatePage: e.addData.templatePage,
                        orderFuc: e.addData.orderFuc,
                        orderFucUrl: e.addData.orderFucUrl
                      };
                    e.treeData.push(r);
                    var s = e.addData.pages.map(function (e) {
                      return e.id;
                    });
                    (n = e.ids).push.apply(n, Object(i["a"])(s)), e.dialogVisible = !1, e.addData = {
                      type: "",
                      url: "",
                      tag: "",
                      pages: [],
                      name: "",
                      icon: "",
                      muti: 0,
                      senior: 0,
                      templatePage: "",
                      orderFuc: 1,
                      orderFucUrl: "",
                      is_custom: 0
                    }, e.confirmLoading = !1;
                  }
                });
              } else e.addData.pages.forEach(function (t) {
                var n = {
                  fa_icon: e.addData.icon,
                  pid: e.menuId,
                  name: e.addData.name,
                  nav_type: e.addData.type,
                  nav_type_name: e.typeOptions[e.addData.type],
                  order: "0",
                  id: t.id,
                  lang: a,
                  muti: e.addData.muti
                };
                e.treeData.push(n), e.dialogVisible = !1;
              });
            }
          });
        },
        selected: function (e) {
          this.addData.icon = e;
        },
        changeType: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s, i, l, d;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (t.addData.url = "", t.addData.tag = "", t.addData.pages = [], t.addData.name = "", t.addData.icon = "", t.addData.muti = 0, t.addData.senior = 0, t.addData.is_custom = 0, t.addData.templatePage = "", t.addData.order = 1, t.addData.orderUrl = "", t.addedLangList = [], t.pageData = [], t.showLang = !1, 0 !== e && 3 !== e) {
                    a.next = 21;
                    break;
                  }
                  return n = {
                    menu_type: t.menuType,
                    nav_type: e
                  }, a.next = 18, Object(o["q"])(n);
                case 18:
                  r = a.sent, s = r.data, 200 !== s.status ? t.$message.error(s.msg) : t.pageData = s.data;
                case 21:
                  if (2 !== e) {
                    a.next = 28;
                    break;
                  }
                  return i = t.ids.toString(), a.next = 25, Object(o["p"])({
                    ids: i,
                    m_id: t.menuId
                  });
                case 25:
                  l = a.sent, d = l.data, 200 !== d.status ? t.$message.error(d.msg) : (t.pageData = d.data.list, t.templatePageList = d.data.tplList);
                case 28:
                  t.$refs.addForm.clearValidate();
                case 29:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getType: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["n"])();
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : e.typeOptions = n.data;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        cancelChange: function () {
          sessionStorage.getItem("formData") && (this.formData = JSON.parse(sessionStorage.getItem("formData"))), sessionStorage.getItem("treeData") && (this.treeData = JSON.parse(sessionStorage.getItem("treeData")));
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["k"])({
                    menu_id: e.menuId
                  });
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.formData.name = n.data.name, e.formData.type = n.data.cn_name, e.menuType = n.data.type, e.treeData = n.data.nav_list || [], sessionStorage.setItem("formData", JSON.stringify(e.formData)), sessionStorage.setItem("treeData", JSON.stringify(e.treeData)), e.dialogVisible = !1, n.data.nav_list.length || (e.emptyText = e.$lang.no_data));
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleChanged: function (e) {},
        cancel: function () {
          this.dialogVisible = !1, this.addData = {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          };
        },
        handleClose: function (e) {
          this.addData = {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          }, e();
        },
        addMenu: function () {
          this.getLanguage(), this.muti = 0, this.addedLangList = [], this.editFlag = !1, this.addData = {
            type: "",
            url: "",
            tag: "",
            pages: [],
            name: "",
            icon: "",
            muti: 0,
            senior: 0,
            templatePage: "",
            orderFuc: 1,
            orderFucUrl: "",
            is_custom: 0
          }, this.dialogVisible = !0;
        },
        saveChange: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.treeData.forEach(function (e) {
                    e.pid = "0";
                  }), a = {
                    del_ids: e.del_ids,
                    menu_id: e.menuId,
                    menu_name: e.formData.name,
                    nav_list: e.treeData
                  }, e.confirmLoading = !0, e.btnLoading = !0, t.next = 6, Object(o["r"])(a);
                case 6:
                  n = t.sent, r = n.data, 200 !== r.status ? (e.$message.error(r.msg), e.confirmLoading = !1, e.btnLoading = !1) : (e.$message.success(r.msg), e.confirmLoading = !1, e.btnLoading = !1, e.getData());
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleDragStart: function (e, t) {},
        handleDragEnter: function (e, t, a) {},
        handleDragLeave: function (e, t, a) {},
        handleDragOver: function (e, t, a) {},
        handleDragEnd: function (e, t, a, n) {},
        handleDrop: function (e, t, a, n) {},
        remove: function (e, t) {
          var a = e.parent,
            n = a.data.son || a.data,
            r = n.findIndex(function (e) {
              return e.id === t.id;
            });
          n.splice(r, 1), this.deepMapTree(t), this.$message.success(this.$lang.successfully_delete);
        },
        deepMapTree: function (e) {
          var t = this,
            a = [];
          Array.isArray(e) ? a = e : a.push(e), a.forEach(function (e) {
            t.del_ids.push(e.id), e.son && e.son.length > 0 && t.deepMapTree(e.son);
          });
        },
        allowDrop: function (e, t, a) {
          return !0;
        },
        allowDrag: function (e) {
          return !0;
        }
