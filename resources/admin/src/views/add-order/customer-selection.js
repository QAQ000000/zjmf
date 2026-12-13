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
        querySearchAsync: function (e, t) {
          var r = this;
          return Object(a["a"])(regeneratorRuntime.mark(function o() {
            var n, a, s;
            return regeneratorRuntime.wrap(function (o) {
              while (1) switch (o.prev = o.next) {
                case 0:
                  return o.next = 2, Object(i["f"])(e);
                case 2:
                  if (n = o.sent, a = n.data, 200 === a.status) {
                    o.next = 7;
                    break;
                  }
                  return r.$message.error(a.msg), o.abrupt("return");
                case 7:
                  a.data.length ? t(a.data) : (s = [{
                    username: r.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(s));
                case 8:
                case "end":
                  return o.stop();
              }
            }, o);
          }))();
        },
        async getOrderCreatePageInfo(flag, pid, uid = this.formData.uid) {
          try {
            const { data } = await i["q"]({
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
