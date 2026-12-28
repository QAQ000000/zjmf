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
        promotionOverridden(row) {
          const price = row.interior_price;
          return Boolean(this.formData.promo_code) && row.cycle !== "free"
            && price != null && price !== "" && Number.isFinite(Number(price)) && Number(price) >= 0;
        },
        buildQuotePayload() {
          const uid = this.formData.uid;
          const rows = this.productArr;
          if (!uid || !rows.length || rows.some(row => !this.rowReady(row))) return;

          return this.$qs.stringify({
            pid: rows.map(row => row.id),
            billingcycle: rows.map(row => row.cycle),
            qty: rows.map(row => row.qty),
            configoption: rows.map(row => this.selectedConfig(row)),
            price_override: rows.map(row => row.interior_price),
            price_override_renew: rows.map(row => row.interior_price_renew),
            uid,
            customfield: rows.map(row => this.selectedCustomFields(row)),
            code: this.formData.promo_code
          });
        },
        clearQuote() {
          this.quoteResult = null;
          this.quoteLoading = false;
          return ++this.quoteVersion;
        },
        validQuote(data) {
          const amount = value => (typeof value === "string" || typeof value === "number")
            && /^\d+(?:\.\d+)?$/.test(value);
          return amount(data.total) && amount(data.subtotal) && amount(data.discount)
            && typeof data.currency?.prefix === "string" && typeof data.currency?.suffix === "string"
            && Array.isArray(data.products) && data.products.length === this.productArr.length
            && data.products.every(product => Array.isArray(product?.child));
        },
        async orderGetTotal() {
          const quoteVersion = this.clearQuote();
          const payload = this.quotePayload;
          if (!payload) return;
          this.quoteLoading = true;
          const current = () => quoteVersion === this.quoteVersion && payload === this.quotePayload;
          try {
            const { data } = await quoteOrder.call(orderApi, payload);
            if (!current()) return;
            if (data?.status !== 200) {
              if (data?.msg === "用户不存在") {
                this.$refs.elForm.validateField("uid", function () {});
              } else {
                this.$message.error(data?.msg || this.$lang.request_failed);
              }
              return;
            }
            if (!this.validQuote(data)) {
              this.$message.error(this.$lang.request_failed);
              return;
            }
            this.quoteResult = {payload, data};
          } catch (error) {
            if (current() && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          } finally {
            if (quoteVersion === this.quoteVersion) this.quoteLoading = false;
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

          const quote = this.asyncOrderData;
          if (!quote) return;
          this.submitLoading = true;
          try {
            const valid = await new Promise(resolve => this.$refs.elForm.validate(resolve));
            if (!valid || this.asyncOrderData !== quote) return;
            const ops = this.productArr.map(row => {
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
            const { data } = await createOrder.call(orderApi, { ...this.formData, ops });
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
