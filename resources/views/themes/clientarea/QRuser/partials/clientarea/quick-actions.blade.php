<section class="col-md-12 col-xl-12">
                <x-qruser.card class="card-body">
                    <h4 class="mb-4 card-title d-flex justify-content-between">
                        <span>{{ $Lang['announcement'] ?? '' }}</span>
                        <a href="news" class="fs-12 font-weight-normal app-overview-b">{{ $Lang['view_more'] ?? '' }}</a>
                    </h4>
@if(($ClientArea['index']['news'] ?? null))
                    <ul class="verti-timeline list-unstyled">
@foreach(($ClientArea['index']['news'] ?? []) as $list)
                        <li class="event-list active" href="newsview?id={{ $list['id'] ?? '' }}">
                            <div class="event-timeline-dot">
                                <i class="bx bx-right-arrow-circle font-size-18"></i>
                            </div>
                            <div class="d-flex">
                                <div class="flex-shrink-0 me-3">
                                    <h5 href="newsview?id={{ $list['id'] ?? '' }}" class="font-size-14">{{ date("Y-m-d H:i", is_numeric(($list['push_time'] ?? null)) ? (int)($list['push_time'] ?? null) : (int)strtotime((string)($list['push_time'] ?? null))) }} <i class="bx bx-right-arrow-alt font-size-16 text-primary align-middle ms-2"></i>
                                    </h5>
                                </div>
                                <div class="flex-grow-1">
                                    <div>
                                        <a href="newsview?id={{ $list['id'] ?? '' }}">
                                            {{ $list['title'] ?? '' }}                                        </a>
                                    </div>
                                </div>
                            </div>
                        </li>
@endforeach
@else
                        <tr>
                            <td colspan="2">
                                <x-qruser.empty>
                                <div class="empty">
                                <img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMCA1NlYyNGg0MHYzMnoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMjYgMzdoMjh2MkgyNnptMCA3aDIwdjJIMjZ6bS02LTIwaDQwdjdIMjB6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
                                <b><p style="text-align:center;"><br>{{ $Lang['nothing'] ?? '' }}</p></b>
                                </div>
                                </x-qruser.empty>
                            </td>
                        </tr>
@endif
                    </ul>
                </x-qruser.card>
            </section>
