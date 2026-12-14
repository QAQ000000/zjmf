        async getLinkAgeList(row, option, parent = option) {
          const loadVersion = row.loadVersion;
          const uid = this.formData.uid;
          const billingcycle = row.cycle;
          const linkageVersion = ++parent.linkageVersion;
          parent.linkageReady = false;
          this.clearQuote();
          const current = () => this.productArr.includes(row) && row.loadVersion === loadVersion
            && this.formData.uid === uid && row.cycle === billingcycle
            && parent.linkageVersion === linkageVersion;
          try {
            const { data } = await loadLinkedOptions.call(serviceApi, {
              pid: row.id,
              uid: uid || undefined,
              billingcycle,
              cid: option.id,
              sub_id: option.option_value
            });
            if (!current()) return;
            if (data?.status !== 200) {
              this.$message.error(data?.msg || this.$lang.request_failed);
              return;
            }
            parent.son = asList(asList(data.data)[0]?.son).map(configureLinkageOption);
            parent.linkageReady = true;
            this.orderGetTotal();
          } catch (error) {
            if (current() && !error?.__CANCEL__) {
              this.$message.error(error?.response?.data?.msg || this.$lang.request_failed);
            }
          }
        },
