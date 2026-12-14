        async productSelectChange(pid, index) {
          const row = this.productArr[index];
          if (!row || row.id !== pid) return;
          row.preferredCycle = undefined;
          row.previousConfig = null;
          return this.loadProduct(row, {newProduct: true});
        },
        productCycleChange(row) {
          return this.loadProduct(row, {selectedCycle: row.cycle});
        },
        async loadProduct(row, {newProduct = false, selectedCycle} = {}) {
          const pid = row.id;
          const uid = this.formData.uid;
          const loadVersion = ++row.loadVersion;
          if (!newProduct && row.configLoaded) {
            row.previousConfig = {
              options: row.optionArr,
              fields: row.customFieldsArr,
              osId: row.dcimOsId,
              osVersion: row.dcimOsVersionId
            };
          }
          const previous = row.previousConfig;
          const cyclesBeforeChange = row.cycleListOptions;
          Object.assign(row, emptyProductConfig());
          this.clearQuote();
          if (!pid) return;

          const current = () => this.productArr.includes(row) && row.id === pid
            && row.loadVersion === loadVersion && this.formData.uid === uid;
          try {
            const cycles = selectedCycle !== undefined
              ? cyclesBeforeChange : await this.getOrderCreatePageInfo(1, pid, uid);
            if (!current()) return;
            const preferredCycle = selectedCycle ?? row.preferredCycle;
            const billingcycle = cycles.find(item => item.value === preferredCycle)?.value ?? cycles[0]?.value;
            if (!billingcycle) return;

            if (selectedCycle !== undefined) {
              row.preferredCycle = billingcycle;
              row.cycle = billingcycle;
              row.cycleListOptions = cycles;
            }
            const { data } = await loadProductConfiguration.call(orderApi, { pid, uid: uid || undefined, billingcycle });
            if (!current()) return;
            if (data?.status !== 200 || !data.product) {
              throw new Error(data?.msg || this.$lang.request_failed);
            }

            const options = asList(data.option).map(option => configureOption(option,
              previous?.options.find(old => old.id === option.id)));
            const customFields = asList(data.custom_fields).map(field => {
              const old = previous?.fields.find(item => item.id === field.id && item.fieldtype === field.fieldtype);
              const fieldvalue = old?.fieldvalue;
              const allowed = field.fieldtype !== "dropdown" || (Array.isArray(field.dropdown_option)
                && field.dropdown_option.includes(fieldvalue));
              return { ...field, fieldvalue: allowed ? fieldvalue : undefined };
            });
            const osOptions = asList(data.os);
            Object.assign(row, {
              name: data.product.name || "",
              cycle: billingcycle,
              preferredCycle: billingcycle,
              cycleListOptions: cycles,
              configLoaded: true,
              optionArr: options,
              customFieldsArr: customFields,
              dcimOsOptions: osOptions,
              dcimOsId: osOptions.find(option => option.id === previous?.osId)?.id ?? osOptions[0]?.id ?? "",
              previousConfig: null
            });
            this.dcimSelectChange(row);
            const previousVersion = row.dcimOsVersionOptions.find(option => option.id === previous?.osVersion);
            if (previousVersion) row.dcimOsVersionId = previousVersion.id;
            this.orderGetTotal();
          } catch (error) {
            if (current() && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || (error?.response ? undefined : error?.message)
                || this.$lang.request_failed);
            }
          }
        },
        dcimSelectChange(row) {
          const system = row.dcimOsOptions.find(option => option.id === row.dcimOsId);
          row.dcimOsVersionOptions = asList(system?.child);
          row.dcimOsVersionId = row.dcimOsVersionOptions[0]?.id ?? "";
        },
        addOtherProduct() {
          this.productArr.push(productRow());
        },
        deleteProduct(index) {
          this.productArr.splice(index, 1);
          this.orderGetTotal();
        },
