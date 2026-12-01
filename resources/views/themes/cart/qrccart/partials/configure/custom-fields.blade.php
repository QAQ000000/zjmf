<!--自定义字段-->
@foreach(($CartConfig['custom_fields'] ?? []) as $custom_fields)
@if(($custom_fields['fieldtype'] ?? null)=="dropdown")
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-3">
<select id="customfield[{{ $custom_fields['id'] ?? '' }}]" name="customfield[{{ $custom_fields['id'] ?? '' }}]"
class="form-control selectpicker" data-style="btn-default" style="border-radius: 0px;" {{ (($custom_fields['required'] ?? null)) ? ('required') : '' }}>
@foreach(($custom_fields['dropdown_option'] ?? []) as $dropdown_option) <option value="{{ $dropdown_option ?? '' }}" @if(($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null)==$dropdown_option)selected="" @endif>
{{ $dropdown_option ?? '' }}</option> @endforeach </select> </div> </div> @elseif(($custom_fields['fieldtype'] ?? null)=="tickbox") <div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-10">
<div class="custom-control custom-checkbox mb-3">
<input name="customfield[{{ $custom_fields['id'] ?? '' }}]" @if(($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null)==1)checked="" @endif type="checkbox"
class="custom-control-input" id="customfields{{ $custom_fields['id'] ?? '' }}">
<label class="custom-control-label"
for="customfields{{ $custom_fields['id'] ?? '' }}">{{ $custom_fields['description'] ?? '' }}</label>
</div>
</div>
</div>
@elseif(($custom_fields['fieldtype'] ?? null)=="textarea")
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-3">
<textarea id="customfield[{{ $custom_fields['id'] ?? '' }}]" name="customfield[{{ $custom_fields['id'] ?? '' }}]"
class="form-control getTextareaVal" style="border-radius: 0px;"
data-object="{{ $custom_fields['required'] ?? '' }}||{{ $custom_fields['regexpr'] ?? '' }}" rows="2"
placeholder="{{ $custom_fields['description'] ?? '' }}" {{ (($custom_fields['required'] ?? null)) ? ('required') : '' }}>{{ (($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null) ?? null) }}</textarea> </div> </div> @else <div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-3">
<input class="form-control getVal" data-object="{{ $custom_fields['required'] ?? '' }}||{{ $custom_fields['regexpr'] ?? '' }}" id="customfield[{{ $custom_fields['id'] ?? '' }}]" name="customfield[{{ $custom_fields['id'] ?? '' }}]" style="border-radius: 0px;"
value="{{ (($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null) ?? null) }}" type="{{ $custom_fields['fieldtype'] ?? '' }}"
placeholder="{{ $custom_fields['description'] ?? '' }}" {{ (($custom_fields['required'] ?? null)) ? ('required') : '' }} />
</div>
</div>
@endif
@endforeach
