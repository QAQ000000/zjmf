        optionTypeChange: function (e) {
          var t = this;
          if (5 === e) {
            var i = {};
            for (var a in (this.subOptionList || []).forEach(function (e) {
              if (-1 === e.option_name.indexOf("|")) {
                if (-1 === e.option_name.indexOf("^")) i.os = [];else {
                  var t = e.option_name.split("^");
                  i[t[0]] = [];
                }
              } else if (-1 !== e.option_name.indexOf("^")) {
                var a = e.option_name.split("|"),
                  o = a[1].split("^");
                i[o[0]] = [];
              }
            }), (this.subOptionList || []).forEach(function (e) {
              if (-1 === e.option_name.indexOf("|")) {
                if (-1 === e.option_name.indexOf("^")) i.os.push(e.option_name);else {
                  var t = e.option_name.split("^");
                  i[t[0]].push(t[1]);
                }
              } else if (-1 === e.option_name.indexOf("^")) {
                var a = e.option_name.split("|");
                i.os.push(a[1]);
              } else {
                var o = e.option_name.split("|"),
                  n = o[1].split("^");
                i[n[0]].push(n[1]);
              }
            }), this.osArr = [], i) this.osArr.push({
              osSvg: this.getOsSvg(a),
              osGroup: a,
              child: i[a]
            });
          } else if (12 === e) {
            var o = {};
            for (var n in (this.subOptionList || []).forEach(function (e) {
              if (-1 === e.option_name.indexOf("|")) {
                if (-1 === e.option_name.indexOf("^")) o[""] = {
                  area: [],
                  country_code: "",
                  sort_order: e.sort_order,
                  id: e.id
                };else {
                  var t = e.option_name.split("^");
                  o[t[1]] = {
                    area: [],
                    country_code: "",
                    sort_order: e.sort_order,
                    id: e.id
                  };
                }
              } else if (-1 !== e.option_name.indexOf("^")) {
                var i = e.option_name.split("|"),
                  a = i[1].split("^");
                o[a[1]] = {
                  area: [],
                  country_code: "",
                  sort_order: e.sort_order,
                  id: e.id
                };
              }
            }), (this.subOptionList || []).forEach(function (e) {
              if (-1 === e.option_name.indexOf("|")) {
                if (-1 === e.option_name.indexOf("^")) o[""].country_code = e.option_name;else {
                  var t = e.option_name.split("^");
                  o[t[1]].country_code = t[0], 3 === t.length && o[t[1]].area.push(t[2]);
                }
              } else if (-1 !== e.option_name.indexOf("^")) {
                var i = e.option_name.split("|"),
                  a = i[1].split("^");
                o[a[1]].country_code = a[0], 3 === a.length && o[a[1]].area.push(a[2]);
              }
            }), this.dataCenterArr = [], o) this.dataCenterArr.push({
              country_code: o[n].country_code,
              city: n,
              selected_area: o[n].area.length ? o[n].area[0] : void 0,
              child: o[n].area,
              sort_order: o[n].sort_order,
              id: o[n].id
            });
            this.dataCenterArr = this.dataCenterArr.sort(this.sortNum);
          } else this.otherSubOptions = [], (this.subOptionList || []).forEach(function (e) {
            -1 !== e.option_name.indexOf("|") ? t.otherSubOptions.push({
              id: e.id,
              option_name: e.option_name.split("|")[1]
            }) : t.otherSubOptions.push({
              id: e.id,
              option_name: e.option_name
            });
          });
        },
        sortNum: function (e, t) {
          return e.sort_order !== t.sort_order ? e.sort_order - t.sort_order : e.id - t.id;
        },
        osArrChange: function (e) {
          var t = this;
          this.demoStr = "", (this.osArr || []).forEach(function (i) {
            i.osSvg === e && (t.osVersionArr = i.child);
          });
        },
        getOsSvg: function (e) {
          var t = 1;
          return t = -1 !== e.toLowerCase().indexOf("windows") ? 1 : -1 !== e.toLowerCase().indexOf("centos") ? 2 : -1 !== e.toLowerCase().indexOf("ubuntu") ? 3 : -1 !== e.toLowerCase().indexOf("debian") ? 4 : -1 !== e.toLowerCase().indexOf("esxi") ? 5 : -1 !== e.toLowerCase().indexOf("xenserver") ? 6 : -1 !== e.toLowerCase().indexOf("freebsd") ? 7 : -1 !== e.toLowerCase().indexOf("fedora") ? 8 : 9, t;
        },
        cityHandleClick: function (e) {
          var t = this;
          (this.dataCenterArr || []).forEach(function (i) {
            i.city === e.city ? i.active = !0 : i.active = !1, t.$forceUpdate();
          });
        },
        setupfeeToPrice: function (e) {
          var t = "";
          return "hsetupfee" === e ? t = "hour" : "dsetupfee" === e ? t = "day" : "ontrialfee" === e ? t = "ontrial" : "msetupfee" === e ? t = "monthly" : "qsetupfee" === e ? t = "quarterly" : "ssetupfee" === e ? t = "semiannually" : "asetupfee" === e ? t = "annually" : "bsetupfee" === e ? t = "biennially" : "tsetupfee" === e ? t = "triennially" : "foursetupfee" === e ? t = "fourly" : "fivesetupfee" === e ? t = "fively" : "sixsetupfee" === e ? t = "sixly" : "sevensetupfee" === e ? t = "sevenly" : "eightsetupfee" === e ? t = "eightly" : "ninesetupfee" === e ? t = "ninely" : "tensetupfee" === e && (t = "tenly"), t;
        },
        asyncOsApi: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.asyncBtnLoading = !0, t.next = 3, Object(s["g"])(e.pid);
                case 3:
                  i = t.sent, a = i.data, e.asyncBtnLoading = !1, 200 !== a.status ? e.$message.error(a.msg) : (e.$message.success(a.msg), e.editConfigPage());
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
