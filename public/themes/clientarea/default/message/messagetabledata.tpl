
<table class="table tablelist">
  <colgroup>
    <col>
    <col>
    <col>
  </colgroup>
  <thead class="thead-light">
    <tr>
      <th style="width: 20px;">
        <div class="custom-control custom-checkbox">
          <input type="checkbox" class="custom-control-input" id="customCheckHead" name="headCheckbox">
          <label class="custom-control-label" for="customCheckHead">&nbsp;</label>
        </div>
      </th>
      <th>{$Lang.title_content}</th>
      <th>{$Lang.submission_time}</th>
      <th>{$Lang.type}</th>
    </tr>
  </thead>
  <tbody>
    {if $Message}
    {foreach $Message as $key=>$list}
    <tr>
      <td>
        <div class="custom-control custom-checkbox">
          <input type="checkbox" class="custom-control-input row-checkbox" id="customCheck{$list.id}">
          <label class="custom-control-label" for="customCheck{$list.id}">&nbsp;</label>
        </div>
      </td>
      <td onclick="openContent({$key},[{$list.id}])" style="cursor: pointer;" data-toggle="modal" data-target=".bs-example-modal-lg">
        {if $list.read_time == '0'}
        <span class="bg-danger d-inline-block rounded-circle mr-1"
          style="width: 6px;height: 6px;margin-bottom: 2px;"></span>
        {/if}
        {$list.title}
      </td>
      <td>{if $list.create_time}{$list.create_time|date="Y-m-d H:i"}{else}-{/if}</td>
      <td>{$Lang[$list.type_text]}</td>
    </tr>
    {/foreach}
    {else}
    <tr>
      <td colspan="8">
        <div class="no-data">{$Lang.nothing}</div>
      </td>
    </tr>
    {/if}
  </tbody>
</table>


<div class="modal fade bs-example-modal-lg" tabindex="-1" role="dialog" aria-labelledby="myExtraLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0" id="myExtraLargeModalLabel">{$Lang.news_details}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div id="msgContent">

        </div>
      </div>
    </div><!-- /.modal-content -->
  </div><!-- /.modal-dialog modal-dialog-centered -->
</div>

{foreach $Message as $key=>$messageItem}
<template id="message-content-{$key}">
  <div>{$messageItem.content|html}</div>
  {if $messageItem.attachment}
  <hr>
  <p class="mb-2">{$Lang.enclosure}:</p>
  {foreach $messageItem.attachment as $attachment}
  <div class="mb-1">
    <a href="{$attachment.path}" target="_blank" rel="noopener noreferrer">{$attachment.name}</a>
  </div>
  {/foreach}
  {/if}
</template>
{/foreach}

<script>
  function openContent(key, ids) {
    const content = document.getElementById('message-content-' + key);
    $('#msgContent').empty();
    if (content) {
      document.getElementById('msgContent').appendChild(content.content.cloneNode(true));
    }

    $.get('/read_messgage', {ids});
  }
</script>
