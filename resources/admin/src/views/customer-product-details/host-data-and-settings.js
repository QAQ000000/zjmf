      changeConfigItem: function (e, t, a) {
        var r = this;
        a.option_value < a.qty_minimum && a.option_value !== a.qty && this.$nextTick(function () {
          r.$set(a, "option_value", a.qty_minimum);
        }), this.applyInterfaceDis = !1;
      },
      proSelectChange: function () {
        this.$router.push({
          query: v()(this.$route.query, {
            id: this.id,
            hid: this.hid
          })
        });
      },
      async getData() {
        const requestHost = this.hid;
        if (!this.hostTaskActive(requestHost)) return;

        this.id = this.$route.query.id;
        this.dataLoading = true;
        const {data: response} = await (0, m.e)(this.id, this.hid);
        if (!this.hostTaskActive(requestHost)) return;
        if (response.status !== 200) {
          this.hasProduct = false;
          this.noProductMsg = response.msg;
          this.dataLoading = false;
          return;
        }

        const data = response.data;
        const host = data.host_data;
        const product = data.product;
        this.info_msg = data.info_msg;
        this.hasProduct = true;
        this.passwordRules = product.password ? JSON.parse(product.password).rule : {};
        this.billingcycleOptions = data.billing_cycle;
        this.domainstatusOptions = data.domain_status_list;
        this.customList = data.custom_field;
        this.customForm = this.getCustomData(data.custom_field_value);
        this.formData.domainstatus = host.domainstatus;
        this.manualInfo = data.manual;
        this.isManual = product.api_type === "manual";
        this.manualProductId = host.upper_reaches_res;
        this.proPending = host.domainstatus;
        this.proColor = host.domainstatus;
        if (data.module_power_status) this.getStatus();

        this.formData.payment = host.payment;
        this.formData.assignedips = "";
        (host.assignedips || []).forEach((ip, index) => {
          this.formData.assignedips += index === host.assignedips.length - 1 ? ip : ip + ",";
        });
        this.formData.billingcycle = host.billingcycle;
        this.cycleInit = host.billingcycle;
        this.renewShow = !["ontrial", "onetime", "free"].includes(host.billingcycle);
        this.formData.productid = host.productid;
        this.formData.regdate = 1000 * host.regdate;
        this.formData.firstpaymentamount = host.firstpaymentamount;
        this.formData.serverid = host.serverid;
        this.formData.dedicatedip = host.dedicatedip;
        this.formData.amount = host.amount;
        this.formData.nextduedate = 1000 * host.nextduedate;
        this.formData.termination_date = 1000 * host.termination_date;
        this.formData.promoid = host.promoid || undefined;
        this.regdateCus = 1000 * host.regdate;
        this.nextduedateCus = 1000 * host.nextduedate;
        this.formData.nextinvoicedate = 1000 * host.nextinvoicedate;
        this.formData.create_time = 1000 * host.create_time;
        this.formData.domain = host.domain;
        this.formData.initiative_renew = host.initiative_renew;
        if (host.billingcycle == "onetime" || host.billingcycle == "free") {
          this.formData.initiative_renew = false;
          this.autoXfDis = true;
        }
        this.formData.ns1 = host.ns1;
        this.formData.ns2 = host.ns2;
        this.dcim = data.dcim;
        this.dcimId = host.dcimid || this.$lang.no;
        this.productType = host.product_type;
        if (this.hid && host.product_type === "dcim" && host.dcimid !== 0 && product.config_option1 !== "bms") {
          this.getPowerStatus();
          this.initPageProgress();
        }

        this.svg = host.svg;
        this.os = host.os;
        this.formData.notes = host.notes;
        (data.host_list || []).forEach(item => {
          if (item.dedicatedip) item.name = item.name + "(" + item.dedicatedip + ")";
        });
        this.hid = data.hostid;
        (data.host_list || []).forEach(item => {
          if (data.hostid === item.id) this.proColor = item.domainstatus.name;
        });
        this.formData.hostid = data.hostid;
        this.formData.orderid = host.orderid;
        this.formData.username = host.username;
        this.formData.password = host.password;
        this.formData.port = host.port || undefined;
        this.formData.remark = host.remark;
        this.serverOptions = data.server_list;

        (data.config_array || []).forEach(option => {
          const type = option.option_type;
          const selections = data.host_option_config;
          if ([1, 2, 3, 6, 8, 10, 13].includes(type)) {
            (selections || []).forEach(selection => {
              if (option.id === selection.configid) option.option_value = selection.optionid;
            });
          } else if ([4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(type)) {
            (selections || []).forEach(selection => {
              if (option.id === selection.configid) {
                option.option_value = selection.qty;
                option.qty = selection.qty;
              }
            });
          } else if (type === 5 || type === 12) {
            const groups = [];
            for (const key in option.sub) {
              const group = option.sub[key];
              const children = [];
              if (type === 5) {
                (group.child || []).forEach(item => children.push({label: item.show_pricing, value: item.id}));
                groups.push({label: key, value: key, icon: group.ico_url, children});
              } else {
                (group.area || []).forEach(item => children.push({label: item.area_zh || "默认节点", value: item.id}));
                groups.push({label: group.option_name, value: group.country_code, icon: group.ico_url, children});
              }
            }
            option.sub = groups;
            if (type === 5) {
              this.osArr = option.sub;
              const first = option.sub[0];
              if (first && first.children.length) this.osReinstallFrom.osSelected = [first.value, first.children[0].value];
            }
            option.option_value = [];
            (selections || []).forEach(selection => {
              (option.sub || []).forEach(group => {
                if (group.children.map(child => child.value).includes(selection.optionid)) {
                  option.option_value.push(group.value);
                  option.option_value.push(selection.optionid);
                }
              });
            });
          } else if (type === 20) {
            option.option_value = selections.filter(selection => selection.configid == option.id)[0].optionid;
            (option.son || []).forEach(child => {
              child.option_value = selections.filter(selection => selection.configid == child.id)[0].optionid;
            });
          }
        });
        this.configArray = data.config_array;
        this.reInstallOsInfo = data;
        (data.module_button || []).forEach(button => { button.loading = false; });
        this.module_buttons = data.module_button;
        const osIndex = ["windows", "centos", "ubuntu", "debian", "esxi", "xenserver", "freebsd", "fedora"]
          .findIndex(name => host.os_url.toLowerCase().includes(name));
        this.osSvg = osIndex !== -1 ? osIndex + 1 : host.os_url === "none" ? 0 : 9;
        this.search.group = data.dcim ? data.dcim.server_group : undefined;
        this.product = data.product;
        this.zjmf_api = data.zjmf_api;
        this.upstream_host = data.upstream_host;
        this.formData.upstream_cost = data.upstream_host ? data.upstream_host.amount : undefined;
        this.pageData = data;
        if (parseFloat(data.credit) <= 0) this.renewUseCredit = 2;
        if (host.upper_reaches_control_mode === "dcim_client") {
          this.getDcimProgress();
          this.loopStatus();
        }
        this.dataLoading = false;
      },
      loopStatus: function () {
        if (!this.hostTaskActive()) return;
        var e = this;
        clearInterval(this.reinstallTimer), this.reinstallTimer = setInterval(function () {
          e.getDcimProgress();
        }, 1e4);
      },
      ipFormatTooltip: function (e) {
        var t = String(e.option_value);
        return (this.configArray || []).forEach(function (a) {
          a.option_type === e.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e.option_value && a.qty_maximum >= e.option_value && (t = a.show_pricing);
          });
        }), t;
      },
      cpuFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          7 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      memFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          9 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      bwFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          11 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      diskFormatTooltip: function (e) {
        var t = String(e);
        return (this.configArray || []).forEach(function (a) {
          14 === a.option_type && (a.sub || []).forEach(function (a) {
            a.qty_minimum <= e && a.qty_maximum >= e && (t = a.show_pricing);
          });
        }), t;
      },
      getCustomOption: function (e) {
        if ("" === e) return [];
        var t = e.split(",");
        return t;
      },
      submitForm: function () {
        var e = this;
        this.formData.configoption = [], this.configArray.forEach(function (t) {
          5 === t.option_type || 12 === t.option_type ? e.formData.configoption[t.id] = t.option_value[1] : 20 == t.option_type ? (e.formData.configoption[t.id] = t.option_value, t.son && t.son.forEach(function (t) {
            e.formData.configoption[t.id] = t.option_value;
          })) : e.formData.configoption[t.id] = t.option_value;
        }), this.formData.custom = [], this.customList.forEach(function (t) {
          e.formData.custom[t.id] = e.customForm[t.id];
        });
        this.$refs.elForm.validate(async valid => {
          if (!valid) return false;
          this.formData.regdate = this.regdateCus;
          this.formData.nextduedate = this.nextduedateCus;
          if (this.productType === "dcimcloud" || this.productType === "dcim" || this.product.api_type === "zjmf_api") {
            this.formData.dcimid = this.dcimId;
          }
          const payload = this.$qs.stringify(this.formData);
          const {data} = await (0, m.h)(payload);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.getData();
          this.$message.success(data.msg);
        });
      },
      cancel: function () {
        this.$router.push({
          name: "abstract",
          query: {
            id: this.id
          }
        });
      },
      getCustomData: function (e) {
        if (e === {}) return {};
        var t = {};
        for (var a in e) t[a] = e[a];
        return t;
      },
