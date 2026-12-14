        clearUid() {
          return this.updateClient("");
        },
        handleSelect(client) {
          if (client.type === "notFound") return;
          this.formData.username = client.username;
          return this.updateClient(client.id);
        },
        updateClient(uid) {
          if (String(uid || "") === String(this.formData.uid)) return;
          this.formData.uid = uid || "";
          this.clearQuote();
          return Promise.all(this.productArr.filter(row => row.id).map(row => this.loadProduct(row)));
        },
        async querySearchAsync(query, callback) {
          const { data } = await searchOrderCustomers(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        async getOrderCreatePageInfo(flag, pid, uid = this.formData.uid) {
          try {
            const { data } = await loadOrderForm.call(orderApi, {
              uid: uid || undefined,
              pid,
              flag: flag || undefined
            });
            if (!data || (data.status != null && data.status !== 200)) {
              throw new Error(data?.msg || this.$lang.request_failed);
            }
            if (flag) {
              const cycles = data.data?.product?.cycle;
              if (!Array.isArray(cycles)) throw new Error(this.$lang.request_failed);
              return cycles.filter(cycle => typeof cycle?.value === "string" && cycle.value !== "");
            }
            const users = asList(data.data?.users);
            const defaultUser = data.data?.default;
            if (defaultUser?.id && !users.some(user => user.id === defaultUser.id)) {
              users.push(defaultUser);
            }
            this.uidOptions = users;
          } catch (error) {
            if (flag) throw error;
            if (!error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          }
        },
