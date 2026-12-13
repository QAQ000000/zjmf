        changeSwitchStatus: function (t) {
          this.statusSwitch = t, this.editUserData();
        },
        CompanySureEnter: function () {
          this.isShowCompanySureSelect = !0;
        },
        editUserData: function (t) {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var i, s, a;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  n.t0 = t, n.next = "company_name" === n.t0 ? 3 : "company_organ_code" === n.t0 ? 5 : "name" === n.t0 ? 7 : "idcard" === n.t0 ? 9 : "companyname" === n.t0 ? 11 : "qq" === n.t0 ? 13 : "phone" === n.t0 ? 15 : "email" === n.t0 ? 17 : "groupid" === n.t0 ? 19 : "sale_id" === n.t0 ? 21 : "createTime" === n.t0 ? 23 : "register_time" === n.t0 ? 25 : 27;
                  break;
                case 3:
                  return e.personInfoInput.companyName.input = !1, n.abrupt("break", 28);
                case 5:
                  return e.personInfoInput.businessLicense.input = !1, n.abrupt("break", 28);
                case 7:
                  return e.personInfoInput.submitPeopleName.input = !1, n.abrupt("break", 28);
                case 9:
                  return e.personInfoInput.cardNumber.input = !1, n.abrupt("break", 28);
                case 11:
                  return e.personInfoInput.companyCopyName.input = !1, n.abrupt("break", 28);
                case 13:
                  return e.personInfoInput.QQ.input = !1, n.abrupt("break", 28);
                case 15:
                  return e.personInfoInput.phone.input = !1, n.abrupt("break", 28);
                case 17:
                  return e.personInfoInput.email.input = !1, n.abrupt("break", 28);
                case 19:
                  return e.personInfoInput.group.input = !1, n.abrupt("break", 28);
                case 21:
                  return e.personInfoInput.sale.input = !1, n.abrupt("break", 28);
                case 23:
                  return e.personInfoInput.createTime.input = !1, n.abrupt("break", 28);
                case 25:
                  return e.personInfoInput.gitterTime.input = !1, n.abrupt("break", 28);
                case 27:
                  return n.abrupt("break", 28);
                case 28:
                  return i = {
                    qq: e.summary.qq,
                    companyname: e.summary.companyname,
                    status: !0 === e.statusSwitch ? 1 : 0,
                    username: e.certificationInfo.name,
                    client_id: Number(e.id),
                    phonenumber: e.summary.phonenumber,
                    email: e.summary.email,
                    groupid: e.customerForm.groupid,
                    sale_id: e.customerForm.sale_id
                  }, n.next = 31, Object(l["n"])(i);
                case 31:
                  if (s = n.sent, a = s.data, 404 === a.status && (e.$message.error(a.msg), e.$router.push("/customer-list")), 200 === a.status) {
                    n.next = 36;
                    break;
                  }
                  return n.abrupt("return", !1);
                case 36:
                  200 === a.status ? e.$message({
                    message: e.$lang.update_success,
                    type: "success"
                  }) : e.$message({
                    message: a.msg,
                    type: "error"
                  });
                case 37:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i, s, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["t"])(t.id);
                case 2:
                  if (n = e.sent, i = n.data, 404 === i.status && (t.$message.error(i.msg), t.$router.push("/customer-list")), 200 === i.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  for (s in t.personInfo = i, t.summary = i.summary, t.accounts_count = i.accounts_count, i.invoices) "draft" !== s && "overdue" !== s && "collections" !== s && (t.invoices[s] = i.invoices[s]);
                  for (a in t.unpaid = t.invoices.unpaid, t.intotal = i.intotal, t.outtotal = i.outtotal, t.income = i.income, t.credit = i.credit, t.host_server = i.host_server, t.host_server) "ticket" !== a && (t.productUseNum = t.host_server[a].active + t.productUseNum, t.productTotalNum = Number(t.host_server[a].total.substr(4)) + t.productTotalNum, t.host_server[a].ratio = "".concat(t.productUseNum / t.productTotalNum * 100, "%"), 0 === t.host_server[a].active && (t.host_server[a].ratio = "0%"));
                  t.other_info = i.other_info, t.ticket = i.ticket, t.other_info.status === t.$lang.normal ? t.statusSwitch = !0 : t.statusSwitch = !1, t.hosts = i.hosts ? i.hosts.reverse() : i.hosts, t.$store.dispatch("addcustomerInfo", i.summary);
                case 23:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getJwt: function (t) {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var i, s, a, r, c, u;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return i = window.open("", "_blank"), n.next = 3, Object(l["w"])(e.id);
                case 3:
                  s = n.sent, a = s.data, 200 !== a.status ? e.$message.error(a.msg) : (r = 7200, c = new Date(1 * new Date() + 1e3 * r), o.a.set("OrfLcI2IqQItv0vS", a.jwt, {
                    expires: c,
                    path: "/"
                  }), localStorage.setItem("OrfLcI2IqQItv0vS", a.jwt), t && 0 === t.button && (u = "/clientarea", i.location = u));
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
