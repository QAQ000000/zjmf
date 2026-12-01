<input type="hidden" name="pid" value="{{ $CartConfig['product']['id'] ?? '' }}" />
<input type="hidden" name="currencyid" value="{{ $CartConfig['dafault_currencyid'] ?? '' }}" />
<input name="qty" type="hidden" value="1" />
@if((isset($addParam['promocode'])))
<input type="hidden" name="promocode" value="{{ $addParam['promocode'] ?? '' }}" />
@endif
@if((isset($addParam['aff'])))
<input type="hidden" name="aff" value="{{ $addParam['aff'] ?? '' }}" />
@endif
@if((isset($addParam['sale'])))
<input type="hidden" name="sale" value="{{ $addParam['sale'] ?? '' }}" />
@endif
