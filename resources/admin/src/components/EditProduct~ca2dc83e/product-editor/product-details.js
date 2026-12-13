        applyGenerationSettings: function (product) {
          var host = product.host || {}, hostRule = host.rule || {};
          var password = product.password || {}, passwordRule = password.rule || {};
          Object.assign(this.editProductFormData, {
            host_show: host.show ?? 0,
            host_prefix: host.prefix ?? "ser",
            host_rule_upper: hostRule.upper ?? 0,
            host_rule_lower: hostRule.lower ?? 0,
            host_rule_num: hostRule.num ?? 1,
            host_rule_len_num: hostRule.len_num ?? 10,
            password_show: password.show ?? 0,
            password_rule_len_num: parseInt(passwordRule.len_num ?? 12),
            password_rule_upper: parseInt(passwordRule.upper ?? 0),
            password_rule_lower: parseInt(passwordRule.lower ?? 0),
            password_rule_num: parseInt(passwordRule.num ?? 0),
            password_rule_special: parseInt(passwordRule.special ?? 0)
          });
        },
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c, n, i, u, s, d, l;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["t"])(e.productId);
                case 2:
                  if (r = t.sent, c = r.data, e.isResource = c.data.product.is_resource || 0, 200 === c.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 7:
                  for (n in e.editProductFormData.publication = c.data.product.publication, e.upstream_auto_setup = c.data.product.upstream_auto_setup || "", e.typeOptions = [], c.data.type) e.typeOptions.push({
                    value: n,
                    label: c.data.type[n]
                  });
                  for (i in e.gidOptions = c.data.product_group, e.editProductFormData.upper_reaches_id = c.data.product.upper_reaches_id, e.pTypeOptions = c.pgrouplist, e.editProductFormData.ptype = c.ptype, e.editProductFormData.product_shopping_url = c.data.product.product_shopping_url, e.editProductFormData.product_group_url = c.data.product.product_group_url, e.upper_reaches_idOptions = c.data.server_group.zjmf_api, e.editProductFormData.name = c.data.product.name, e.editProductFormData.type = c.data.product.type, e.editProductFormData.gid = c.data.product.gid, e.editProductFormData.description = c.data.product.description, e.editProductFormData.welcome_email = c.data.product.welcome_email ? c.data.product.welcome_email : c.data.default_welcome_email, e.editProductFormData.stock_control = c.data.product.stock_control, e.editProductFormData.qty = c.data.product.qty, e.editProductFormData.is_featured = c.data.product.is_featured, e.editProductFormData.hidden = c.data.product.hidden, e.editProductFormData.is_truename = c.data.product.is_truename, e.editProductFormData.retired = c.data.product.retired, e.editProductFormData.clientscount = c.data.product.clientscount, e.editProductFormData.pay_ontrial_num_rule = Number(c.data.product.pay_type.pay_ontrial_num_rule) || 0, e.editProductFormData.clientscount_rule = Number(c.data.product.pay_type.clientscount_rule) || 0, e.editProductFormData.cancel_control = c.data.product.cancel_control, e.editProductFormData.is_bind_phone = c.data.product.is_bind_phone, e.$set(e.editProductFormData, "upstream_ontrial_status", c.data.product.upstream_ontrial_status), e.applyGenerationSettings(c.data.product), e.pay_typeOptions = [], c.data.product_paytype) u = {
                    value: i,
                    label: c.data.product_paytype[i]
                  }, "hour" !== i && "day" !== i && e.pay_typeOptions.push(u);
                  for (s in e.auto_terminate_emailOptions = c.data.autoterminateemail, e.editProductFormData.pay_type = c.data.product.pay_type.pay_type, e.editProductFormData.pay_method = c.data.product.pay_method, e.editProductFormData.allow_qty = c.data.product.allow_qty, e.editProductFormData.auto_terminate_email = c.data.product.auto_terminate_email, e.editProductFormData.pay_day_cycle = c.data.product.pay_type.pay_day_cycle, e.editProductFormData.pay_hour_cycle = c.data.product.pay_type.pay_hour_cycle, e.editProductFormData.pay_ontrial_cycle_type = c.data.product.pay_type.pay_ontrial_cycle_type, e.currencies = c.data.currencies, e.pricing = c.data.pricing, e.tempTableData = e.priceData(e.currencies, e.pricing), c.data.product.api_type, e.getUpstreamPrice(), e.editProductFormData.pay_ontrial_status = c.data.product.pay_type.pay_ontrial_status, e.editProductFormData.pay_ontrial_condition = c.data.product.pay_type.pay_ontrial_condition, e.editProductFormData.pay_ontrial_cycle = c.data.product.pay_type.pay_ontrial_cycle, e.editProductFormData.pay_ontrial_num = c.data.product.pay_type.pay_ontrial_num, c.data.pay_ontrial_condition) "wechat" !== s && (e.pay_ontrial_conditionOptions[s] = c.data.pay_ontrial_condition[s]);
                  for (d in e.customfields = c.data.customfields, e.type_listOption = c.data.customfields_type, e.configoptionlinksOptions = c.data.config_groups, e.editProductFormData.configoptionlinks = c.data.config_links.length ? Object(a["a"])(new Set(c.data.config_links)) : [], e.groupSelectChange(e.editProductFormData.configoptionlinks), e.editProductFormData.config_options_upgrade = c.data.product.config_options_upgrade, e.editProductFormData.upgradepackages = c.data.upgrade_product_ids, e.editProductFormData.upgrade_email = c.data.product.upgrade_email, e.affiliatepaytypeOptions = [], c.data.custom_brokerage) l = {
                    value: d,
                    label: c.data.custom_brokerage[d]
                  }, e.affiliatepaytypeOptions.push(l);
                  e.editProductFormData.affiliate_pay_amount = c.data.product.affiliate_pay_amount, e.editProductFormData.affiliate_pay_type = c.data.product.affiliate_pay_type, e.editProductFormData.affiliateonetime = c.data.product.affiliateonetime, e.hierarchy_cats = c.data.hierarchy_cats, e.editProductFormData.server_group = c.data.product.server_group, ["zjmf_api", "whmcs"].includes(c.data.product.api_type) && e.getUpstreamProducts(), e.editProductFormData.auto_setup = c.data.product.auto_setup, e.product = c.data.product, e.editProductFormData.server_group && e.getModule(e.editProductFormData.server_group), c.rows && (e.editProductFormData.afpid = c.rows.id, e.editProductFormData.affiliate_enabled = c.rows.affiliate_enabled, e.editProductFormData.affiliate_bates = c.rows.affiliate_bates, e.editProductFormData.affiliate_type = 0 === c.rows.affiliate_type ? 1 : c.rows.affiliate_type, e.editProductFormData.affiliate_is_renew = c.rows.affiliate_is_renew, e.editProductFormData.affiliate_renew = c.rows.affiliate_renew, e.editProductFormData.affiliate_renew_type = 0 === c.rows.affiliate_renew_type ? 1 : c.rows.affiliate_renew_type), e.typeArr = c.pgrouplist, 0 === c.data.product.groupid ? "dcimcloud" === c.data.product.type || "cloud" === c.data.product.type ? e.editProductFormData.groupid = 1 : "dcim" === c.data.product.type || "server" === c.data.product.type ? e.editProductFormData.groupid = 2 : e.editProductFormData.groupid = 3 : e.editProductFormData.groupid = c.data.product.groupid, e.serverGroup = c.data.server_group, "本地接口" === c.data.api_type[0].name_zh && (c.data.api_type[0].name_zh = "自动化接口", e.api_typeOptions = c.data.api_type), "manual" === c.data.product.api_type ? (e.server_groupOptions = c.data.server_group.zjmf_api, e.api_typeOptions = e.api_typeOptions.filter(function (e) {
                    return "zjmf_api" != e.name;
                  }), e.api_typeOptions.push({
                    name: "manual",
                    name_zh: "供应商资源"
                  })) : e.server_groupOptions = c.data.server_group[c.data.product.api_type || "normal"], e.editProductFormData.api_type = c.data.product.api_type || "normal", "whmcs" === c.data.product.api_type && (e.editProductFormData.api_type = "zjmf_api"), e.savedApiType = c.data.product.api_type, e.editProductFormData.upstream_price_type = c.data.product.upstream_price_type, e.editProductFormData.upstream_price_value = c.data.product.upstream_price_value, e.editProductFormData.upstream_pid = c.data.product.upstream_pid, e.$valIsNull(e.server_groupOptions) || 0 != e.server_groupOptions.filter(function (t) {
                    return t.id == e.editProductFormData.server_group;
                  }).length && (e.zjmfApitypeShow = e.server_groupOptions.filter(function (t) {
                    return t.id == e.editProductFormData.server_group;
                  })[0].type), e.apiTypeChange(), e.optTypeChange(), e.upstream_pay_ontrial_condition = c.data.upstream_pay_ontrial_condition;
                case 92:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        test: function () {},
