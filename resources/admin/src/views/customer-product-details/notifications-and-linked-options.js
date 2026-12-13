      async pushMsg() {
        const {data} = await (0, l.i)({id: this.hid, func: "pushHostInfo"});
        if (data.status !== 200) return this.$message.error(data.msg);
        this.$message.success(data.msg);
        this.pushMsgDialogVisible = false;
      },
      async getLinkAgeList(option) {
        const {data} = await (0, m.a)({
          uid: this.$route.query.id,
          pid: this.product.id,
          cid: option.id,
          sub_id: option.option_value
        });
        if (data.status != 200) return this.$message.error(data.msg);
        const children = data.data[0].son.map(child => {
          child.option_value = Number(child.checkSubId);
          return child;
        });
        this.configArray.forEach(config => {
          if (config.option_type == 20) config.son = children;
        });
      },
      async getLinkAgeListTwo(option) {
        const {data} = await (0, m.a)({
          uid: this.$route.query.id,
          pid: this.product.id,
          cid: option.id,
          sub_id: option.option_value
        });
        if (data.status != 200) return this.$message.error(data.msg);
        const children = data.data[0].son.map(child => {
          child.option_value = Number(child.checkSubId);
          return child;
        });
        this.configArray.forEach(config => {
          if (config.option_type == 20) config.son = children;
        });
      },
