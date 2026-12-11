export default function (module, exports, requireModule) {
  const {b: importProducts, g: getImportOptions, k: getUpstreamProducts} = requireModule('0085');
  const formDefaults = supplierId => ({
    grouping: '', upperReaches: supplierId || '', commodity: [], percentage: 100, classification: ''
  });

  module.exports = {
    data() {
      const id = this.$route.query.id;
      return {
        id, importdialogVisible: false, btnLoading: false, optionLoading: false,
        formData: formDefaults(id),
        rules: {
          grouping: [{required: true, message: this.$lang.please_select_group, trigger: 'change'}],
          upperReaches: [{required: true, message: this.$lang.please_select_upstream, trigger: 'change'}],
          commodity: [{type: 'array', required: true, message: this.$lang.please_select_goods, trigger: 'change'}],
          percentage: [{
            type: 'integer', required: true, min: 100, max: 200, trigger: 'change',
            message: this.$lang.price_local_upstream + ' (100–200%)'
          }]
        },
        localGroupingList: [], upperReachesList: [], commodityList: [], classificationList: [],
        currencyForm: {currency: '', upstream_currency: '', rate: ''}
      };
    },
    created() {
      this.$eventBus.$on('importGoods', this.open);
    },
    async mounted() {
      if (this.id) await this.upperReachesChange();
      await this.getList();
    },
    beforeDestroy() {
      this.$eventBus.$off('importGoods', this.open);
    },
    methods: {
      open(visible) {
        this.importdialogVisible = visible;
        this.getList();
        this.$refs.importForm?.clearValidate();
      },
      close() {
        this.formData = formDefaults(this.id);
        this.importdialogVisible = false;
        this.$refs.importForm.clearValidate();
      },
      async currencyDiff() {
        const valid = await this.$refs.importForm.validate().catch(() => false);
        if (!valid) return;

        const {currency, upstream_currency, rate} = this.currencyForm;
        if (currency === upstream_currency) return this.submitForm();

        const lang = this.$lang;
        const render = this.$createElement;
        const message = render('div', [
          lang.local_currency_store_tips, render('br'),
          lang.local_currency_store_tips1 + ': ', render('strong', [currency]), render('br'),
          lang.local_currency_store_tips2 + ': ', render('strong', [upstream_currency]), render('br'),
          lang.local_currency_store_tips3 + ': ' + lang.local_currency_store_tips4
        ]);
        const result = await this.$prompt(message, lang.hint, {
          confirmButtonText: lang.confirm, cancelButtonText: lang.cancel, inputType: 'number',
          inputValue: rate == null ? '' : String(rate)
        }).catch(() => null);
        if (result) await this.submitForm(result.value);
      },
      async submitForm(rate) {
        const {grouping, upperReaches, percentage, classification, commodity} = this.formData;
        const data = new FormData();
        data.append('gid', grouping);
        data.append('upstream_price_type', 'percent');
        data.append('upstream_price_value', percentage);
        data.append('ptype', classification);
        data.append('zjmf_finance_api_id', upperReaches);
        if (rate) data.append('rate', rate);

        const products = new Map(this.commodityList.flatMap(group => group.products)
          .map(product => [String(product.id), product.name]));
        for (const id of commodity) {
          if (products.has(String(id))) data.append('productnames[' + id + ']', products.get(String(id)));
        }

        this.btnLoading = true;
        try {
          const {data: result} = await importProducts(data);
          if (Number(result.status) !== 200) return this.$message.error(result.msg);
          this.$message.success(result.msg);
          this.importdialogVisible = false;
          this.$eventBus.$emit('commodity_List');
        } finally {
          this.btnLoading = false;
        }
      },
      async upperReachesChange() {
        this.commodityList = [];
        this.formData.commodity = [];
        this.optionLoading = true;
        try {
          const {data: result} = await getUpstreamProducts({id: this.formData.upperReaches});
          if (Number(result.status) !== 200) return this.$message.error(result.msg);
          this.commodityList = result.data;
          this.currencyForm = {
            currency: result.currency, upstream_currency: result.upstream_currency, rate: result.rate
          };
        } finally {
          this.optionLoading = false;
        }
      },
      async getList() {
        const {data: result} = await getImportOptions();
        if (Number(result.status) !== 200) return this.$message.error(result.msg);
        this.localGroupingList = result.data.groupdata;
        this.upperReachesList = result.data.apis;
        this.classificationList = result.data.ptype;
      }
    }
  };
}
