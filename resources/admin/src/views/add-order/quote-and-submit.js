        rowReady(row) {
          return Boolean(row.id) && row.configLoaded && Boolean(row.cycle)
            && row.cycleListOptions.some(cycle => cycle.value === row.cycle)
            && row.optionArr.every(option => option.linkageReady !== false);
        },
        selectedConfig(row) {
          const config = {};
          for (const option of row.optionArr) {
            let value = option.option_value;
            if (option.option_type === 5 || option.option_type === 12) {
              value = Array.isArray(value) && value.length > 1 ? value[value.length - 1] : undefined;
            }
            if (value != null && value !== "") config[option.id] = value;
            for (const child of option.son || []) {
              if (child.option_value != null && child.option_value !== "") {
                config[child.id] = child.option_value;
              }
            }
          }
          return config;
        },
        selectedCustomFields(row) {
          return Object.fromEntries(row.customFieldsArr.map(field => [field.id, field.fieldvalue]));
        },
        clearQuote() {
          this.asyncOrderData = undefined;
          this.youhuiFlag = false;
          return ++this.quoteVersion;
        },
        async orderGetTotal() {
          const quoteVersion = this.clearQuote();
          const uid = this.formData.uid;
          const rows = this.productArr.filter(row => row.id);
          if (!uid || !rows.length || rows.some(row => !this.rowReady(row))) return;

          const params = {
            pid: rows.map(row => row.id),
            billingcycle: rows.map(row => row.cycle),
            qty: rows.map(row => row.qty),
            configoption: rows.map(row => this.selectedConfig(row)),
            price_override: rows.map(row => row.interior_price),
            price_override_renew: rows.map(row => row.interior_price_renew),
            uid,
            customfield: rows.map(row => this.selectedCustomFields(row)),
            code: this.formData.promo_code
          };
          try {
            const { data } = await quoteOrder.call(orderApi, this.$qs.stringify(params));
            if (quoteVersion !== this.quoteVersion || uid !== this.formData.uid) return;
            if (data?.status !== 200) {
              if (data?.msg === "用户不存在") {
                this.$refs.elForm.validateField("uid", function () {});
              } else {
                this.$message.error(data?.msg || this.$lang.request_failed);
              }
              return;
            }
            this.asyncOrderData = data;
            this.youhuiFlag = Boolean(data.saleproducts);
          } catch (error) {
            if (quoteVersion === this.quoteVersion && uid === this.formData.uid && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          }
        },
        async submitOrder() {
          if (this.submitLoading) return;
          const uid = this.formData.uid;
          if (!uid) {
            this.$message.warning(this.$lang.select_client);
            return;
          }
          if (!this.productArr[0]?.id) {
            this.$message.warning(this.$lang.select_product);
            return;
          }
          if (this.productArr.some(row => !row.id)) {
            this.$message.warning(this.$lang.select_product_message);
            return;
          }
          if (this.productArr.some(row => !this.rowReady(row))) {
            this.$message.warning(this.$lang.select_payment_period);
            return;
          }

          this.submitLoading = true;
          try {
            const valid = await new Promise(resolve => this.$refs.elForm.validate(resolve));
            if (!valid || this.formData.uid !== uid) return;
            if (this.productArr.some(row => !this.rowReady(row))) {
              this.$message.warning(this.$lang.select_payment_period);
              return;
            }
            this.formData.ops = this.productArr.map(row => {
              const version = row.dcimOsVersionOptions.find(option => option.id === row.dcimOsVersionId);
              return {
                pid: row.id,
                billingcycle: row.cycle,
                qty: row.qty,
                interior_price: row.interior_price,
                interior_price_renew: row.interior_price_renew,
                customfield: this.selectedCustomFields(row),
                configoptions: this.selectedConfig(row),
                os: version ? { [version.id]: version.name } : {}
              };
            });
            const { data } = await createOrder.call(orderApi, this.formData);
            if (data?.status !== 200) {
              this.$message.error(data?.msg || this.$lang.request_failed);
              return;
            }
            this.$message.success(data.msg);
            this.$router.push({ path: "order-detail", query: { id: data.data.orderid } });
          } catch (error) {
            if (!error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          } finally {
            this.submitLoading = false;
          }
        },
        checkCustomFields: function (e) {
          var t = new RegExp(/^(((ht|f)tps?):\/\/)?[\w-]+(\.[\w-]+)+([\w.,@?^=%&:/~+#-]*[\w@?^=%&/~+#-])?$/);
          return t.test(e);
        },
