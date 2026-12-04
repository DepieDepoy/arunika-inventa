
<aside class="sidebar sidebar-default sidebar-white sidebar-base navs-rounded-all">

    {{-- =====================================================
         SIDEBAR HEADER
    ====================================================== --}}
    <div class="sidebar-header d-flex align-items-center justify-content-start">

        <a href="{{ url('/dashboard/home') }}" class="navbar-brand">

            <div class="logo-main vasetra-logo">

                {{-- LOGO NORMAL --}}
                <div class="logo-normal">
                    <img src="{{ asset('assets/images/auth/vasetra.png') }}"
                         alt="{{ __('VASETRA') }}">
                </div>

                {{-- LOGO MINI --}}
                <div class="logo-mini">
                    <img src="{{ asset('assets/images/auth/v-vasetra.png') }}"
                         alt="{{ __('VASETRA') }}">
                </div>

            </div>

        </a>

        <div class="sidebar-toggle"
             data-toggle="sidebar"
             data-active="true">

            <i class="icon">

                <svg width="20"
                     height="20"
                     viewBox="0 0 24 24"
                     fill="none"
                     xmlns="http://www.w3.org/2000/svg">

                    <path d="M4.25 12.2744L19.25 12.2744"
                          stroke="currentColor"
                          stroke-width="1.5"
                          stroke-linecap="round"
                          stroke-linejoin="round"/>

                    <path d="M10.2998 18.2988L4.2498 12.2748L10.2998 6.24976"
                          stroke="currentColor"
                          stroke-width="1.5"
                          stroke-linecap="round"
                          stroke-linejoin="round"/>

                </svg>

            </i>

        </div>

    </div>


    {{-- =====================================================
         SIDEBAR BODY
    ====================================================== --}}
    <div class="sidebar-body pt-0 data-scrollbar">

        <div class="sidebar-list">

            <ul class="navbar-nav iq-main-menu" id="sidebar-menu">


                {{-- =================================================
                     HOME
                ================================================== --}}
                <li class="nav-item static-item">

                    <a class="nav-link static-item disabled"
                       href="#"
                       tabindex="-1">

                        <span class="default-icon">{{ __('Home') }}</span>
                        <span class="mini-icon">-</span>

                    </a>

                </li>


                {{-- =================================================
                     DASHBOARD
                ================================================== --}}
                <li class="nav-item">

                    <a class="nav-link {{ request()->routeIs('dashboard*') ? 'active' : '' }}"
                       aria-current="{{ request()->routeIs('dashboard*') ? 'page' : 'false' }}"
                       href="{{ url('/dashboard/home') }}">

                        <i class="icon">

                            <svg width="20"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 xmlns="http://www.w3.org/2000/svg"
                                 class="icon-20">

                                <path opacity="0.4"
                                      d="M16.0756 2H19.4616C20.8639 2 22.0001 3.14585 22.0001 4.55996V7.97452C22.0001 9.38864 20.8639 10.5345 19.4616 10.5345H16.0756C14.6734 10.5345 13.5371 9.38864 13.5371 7.97452V4.55996C13.5371 3.14585 14.6734 2 16.0756 2Z"
                                      fill="currentColor"/>

                                <path fill-rule="evenodd"
                                      clip-rule="evenodd"
                                      d="M4.53852 2H7.92449C9.32676 2 10.463 3.14585 10.463 4.55996V7.97452C10.463 9.38864 9.32676 10.5345 7.92449 10.5345H4.53852C3.13626 10.5345 2 9.38864 2 7.97452V4.55996C2 3.14585 3.13626 2 4.53852 2ZM4.53852 13.4655H7.92449C9.32676 13.4655 10.463 14.6114 10.463 16.0255V19.44C10.463 20.8532 9.32676 22 7.92449 22H4.53852C3.13626 22 2 20.8532 2 19.44V16.0255C2 13.6114 3.13626 13.4655 4.53852 13.4655ZM19.4615 13.4655H16.0755C13.537 13.4655 13.537 14.6114 13.537 16.0255V19.44C13.537 20.8532 14.6732 22 16.0755 22H19.4615C22 22 22 19.44V16.0255C22 13.6114 20.8637 13.4655 19.4615 13.4655Z"
                                      fill="currentColor"/>

                            </svg>

                        </i>

                        <span class="item-name">{{ __('Dashboard') }}</span>

                    </a>

                </li>


                <li>
                    <hr class="hr-horizontal">
                </li>

                
                {{-- =================================================
                     CALENDAR
                ================================================== --}}
                <li class="nav-item">

                    <a class="nav-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}"
                       aria-current="{{ request()->routeIs('calendar.*') ? 'page' : 'false' }}"
                       href="{{ route('calendar.index') }}">

                        <i class="icon">

                            <svg class="icon-20"
                                 width="20"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 xmlns="http://www.w3.org/2000/svg">

                                <path opacity="0.4"
                                      d="M17 3V5M7 3V5M3.5 9H20.5"
                                      stroke="currentColor"
                                      stroke-width="1.5"
                                      stroke-linecap="round"
                                      stroke-linejoin="round"/>

                                <path fill-rule="evenodd"
                                      clip-rule="evenodd"
                                      d="M5.5 4H18.5C19.8807 4 21 5.11929 21 6.5V18.5C21 19.8807 19.8807 21 18.5 21H5.5C4.11929 21 3 19.8807 3 18.5V6.5C3 5.11929 4.11929 4 5.5 4Z"
                                      stroke="currentColor"
                                      stroke-width="1.5"
                                      stroke-linecap="round"
                                      stroke-linejoin="round"/>

                                <path d="M7 13H9M11 13H13M15 13H17M7 17H9M11 17H13M15 17H17"
                                      stroke="currentColor"
                                      stroke-width="1.5"
                                      stroke-linecap="round"/>

                            </svg>

                        </i>

                        <span class="item-name">{{ __('Calendar') }}</span>

                    </a>

                </li>


                {{-- =================================================
                     PERSETUJUAN SAYA (approval berjenjang)
                ================================================== --}}
                @php
                    $menuMyApprovals = \App\Models\ApprovalStep::query()->where('company_id', auth()->user()->company_id)->where('approver_id', auth()->id())->where('status', 'pending')->count();
                @endphp
                @if($menuMyApprovals || \App\Support\PlanFeatures::has((int) auth()->user()->company_id, \App\Support\PlanFeatures::APPROVAL_CHAIN))
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('approvals.*') ? 'active' : '' }}"
                       aria-current="{{ request()->routeIs('approvals.*') ? 'page' : 'false' }}"
                       href="{{ route('approvals.index') }}">
                        <i class="icon">
                            <svg class="icon-20" width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4" d="M16.34 2.75H7.67C4.65 2.75 2.75 4.89 2.75 7.92V16.08C2.75 19.11 4.64 21.25 7.67 21.25H16.34C19.36 21.25 21.25 19.11 21.25 16.08V7.92C21.25 4.89 19.36 2.75 16.34 2.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M8.44 12L10.81 14.37L15.55 9.63" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </i>
                        <span class="item-name">{{ __('Persetujuan Saya') }}</span>
                        @if($menuMyApprovals)<span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $menuMyApprovals }}</span>@endif
                    </a>
                </li>
                @endif

                {{-- =================================================
                     KELUHAN (QR) — fitur public_complaint
                ================================================== --}}
                @php
                    $menuComplaintOn = (auth()->user()->hasPermission('complaint.view') || auth()->user()->hasPermission('complaint.manage'))
                        && \App\Support\PlanFeatures::has((int) auth()->user()->company_id, \App\Support\PlanFeatures::PUBLIC_COMPLAINT);
                    $menuNewComplaints = $menuComplaintOn
                        ? \App\Support\BranchAccess::scopeBranches(\App\Models\Complaint::query()->where('company_id', auth()->user()->company_id)->where('status', 'new'))->count()
                        : 0;
                @endphp
                @if($menuComplaintOn)
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('complaints.*') ? 'active' : '' }}"
                       href="{{ route('complaints.index', $menuNewComplaints ? ['status' => 'new'] : []) }}">
                        <i class="icon">
                            <svg class="icon-20" width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4" d="M3 10.5V13.5C3 14.6 3.9 15.5 5 15.5H6L10.5 19V5L6 8.5H5C3.9 8.5 3 9.4 3 10.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
                                <path d="M14.5 8.5C15.7 9.3 16.5 10.6 16.5 12C16.5 13.4 15.7 14.7 14.5 15.5M17.5 5.5C19.6 7 21 9.4 21 12C21 14.6 19.6 17 17.5 18.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                            </svg>
                        </i>
                        <span class="item-name">{{ __('Keluhan (QR)') }}</span>
                        @if($menuNewComplaints)<span class="badge rounded-pill bg-danger ms-auto">{{ $menuNewComplaints }}</span>@endif
                    </a>
                </li>
                @endif


                {{-- =================================================
                     LAPORAN
                ================================================== --}}
                @if(auth()->user()->hasPermission('report.view'))
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}"
                       aria-current="{{ request()->routeIs('reports.*') ? 'page' : 'false' }}"
                       href="{{ route('reports.index') }}">
                        <i class="icon">
                            <svg class="icon-20" width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4" d="M7.33 14.49L9.71 11.4L12.42 13.53L14.75 10.53" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path fill-rule="evenodd" clip-rule="evenodd" d="M7.67 2.75H16.34C19.36 2.75 21.25 4.89 21.25 7.92V16.08C21.25 19.11 19.36 21.25 16.34 21.25H7.67C4.64 21.25 2.75 19.11 2.75 16.08V7.92C2.75 4.89 4.65 2.75 7.67 2.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </i>
                        <span class="item-name">{{ __('Laporan') }}</span>
                    </a>
                </li>
                @endif


                <li>
                    <hr class="hr-horizontal">
                </li>

                {{-- =================================================
                     PAGES
                ================================================== --}}
                <li class="nav-item static-item">

                    <a class="nav-link static-item disabled"
                       href="#"
                       tabindex="-1">

                        <span class="default-icon">{{ __('Pages') }}</span>
                        <span class="mini-icon">-</span>

                    </a>

                </li>


                {{-- =================================================
                     MASTER DATA
                ================================================== --}}
                @if(
                    auth()->user()->hasPermission('category.view') ||
                    auth()->user()->hasPermission('subcategory.view') ||
                    auth()->user()->hasPermission('vendor.view') ||
                    auth()->user()->hasPermission('location.view')
                )

                    @php
                        $masterDataActive =
                            request()->routeIs('category.*') ||
                            request()->routeIs('subcategory.*') ||
                            request()->routeIs('vendor.*') ||
                            request()->routeIs('locations.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $masterDataActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-master-data"
                           role="button"
                           aria-expanded="{{ $masterDataActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-master-data">

                            <i class="icon">

                                <svg class="icon-20"
                                     width="20"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     xmlns="http://www.w3.org/2000/svg">

                                    <path opacity="0.4"
                                          d="M13.3051 5.88243V6.06547C12.8144 6.05584 12.3237 6.05584 11.8331 6.05584V5.89206C11.8331 5.22733 11.2737 4.68784 10.6064 4.68784H9.63482C8.52589 4.68784 7.62305 3.80152 7.62305 2.72254C7.62305 2.32755 7.95671 2 8.35906 2C8.77123 2 9.09508 2.32755 9.09508 2.72254C9.09508 3.01155 9.34042 3.24276 9.63482 3.24276H10.6064C12.0882 3.2524 13.2953 4.43736 13.3051 5.88243Z"
                                          fill="currentColor"/>

                                    <path fill-rule="evenodd"
                                          clip-rule="evenodd"
                                          d="M15.164 6.08279C15.4791 6.08712 15.7949 6.09145 16.1119 6.09469C19.5172 6.09469 22 8.52241 22 11.875V16.1813C22 19.5339 19.5172 21.9616 16.1119 21.9616C14.7478 21.9905 13.3837 22.0001 12.0098 22.0001C10.6359 22.0001 9.25221 21.9905 7.88813 21.9616C4.48283 21.9616 2 19.5339 2 16.1813V11.875C2 8.52241 4.48283 6.09469 7.89794 6.09469C9.18351 6.07542 10.4985 6.05615 11.8332 6.05615C12.3238 6.05615 12.8145 6.05615 13.3052 6.06579C13.9238 6.06579 14.5425 6.07427 15.164 6.08279Z"
                                          fill="currentColor"/>

                                </svg>

                            </i>

                            <span class="item-name">{{ __('Master Data') }}</span>

                            <i class="right-icon">

                                <svg class="icon-18"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="18"
                                     fill="none"
                                     viewBox="0 0 24 24"
                                     stroke="currentColor">

                                    <path stroke-linecap="round"
                                          stroke-linejoin="round"
                                          stroke-width="2"
                                          d="M9 5l7 7-7 7"/>

                                </svg>

                            </i>

                        </a>


                        <ul class="sub-nav collapse {{ $masterDataActive ? 'show' : '' }}"
                            id="sidebar-master-data"
                            data-bs-parent="#sidebar-menu">


                            {{-- CATEGORY --}}
                            @if(auth()->user()->hasPermission('category.view'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('category.*') ? 'active' : '' }}"
                                       href="{{ route('category.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">B</i>

                                        <span class="item-name">{{ __('Category') }}</span>

                                    </a>

                                </li>

                            @endif


                            {{-- SUB CATEGORY --}}
                            @if(auth()->user()->hasPermission('subcategory.view'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('subcategory.*') ? 'active' : '' }}"
                                       href="{{ route('subcategory.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">B</i>

                                        <span class="item-name">{{ __('Sub Category') }}</span>

                                    </a>

                                </li>

                            @endif


                            {{-- VENDOR --}}
                            @if(auth()->user()->hasPermission('vendor.view'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('vendor.*') ? 'active' : '' }}"
                                       href="{{ route('vendor.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">B</i>

                                        <span class="item-name">{{ __('Vendor') }}</span>

                                    </a>

                                </li>

                            @endif

                            {{-- LOKASI (ruangan / area per cabang) --}}
                            @if(auth()->user()->hasPermission('location.view'))
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('locations.*') ? 'active' : '' }}" href="{{ route('locations.index') }}">
                                        <i class="icon"><svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg></i>
                                        <span class="item-name">{{ __('Lokasi') }}</span>
                                    </a>
                                </li>
                            @endif

                        </ul>

                    </li>

                @endif


                {{-- =================================================
                     ASSET
                ================================================== --}}
                @if(
                    auth()->user()->hasPermission('asset.view') ||
                    auth()->user()->hasPermission('asset.import') ||
                    auth()->user()->hasPermission('asset.dispose') ||
                    auth()->user()->hasPermission('asset.dispose_approve') ||
                    auth()->user()->hasPermission('asset.request') ||
                    auth()->user()->hasPermission('asset.request_approve') ||
                    auth()->user()->hasPermission('asset.my') ||
                    auth()->user()->hasPermission('asset_audit.view') ||
                    auth()->user()->hasPermission('asset_audit.scan')
                )

                    @php
                        $assetActive = request()->routeIs('assets.*') || request()->routeIs('my-assets.*') || request()->routeIs('asset-audits.*') || request()->routeIs('asset-requests.*') || request()->routeIs('maintenance.confirmations.*') || request()->routeIs('handovers.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $assetActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-asset"
                           role="button"
                           aria-expanded="{{ $assetActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-asset">

                            <i class="icon">

                                <svg class="icon-20"
                                     width="20"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     xmlns="http://www.w3.org/2000/svg">

                                    <path opacity="0.4"
                                          d="M11.9912 18.6215L5.49945 21.864C5.00921 22.1302 4.39768 21.9525 4.12348 21.4643C4.0434 21.3108 4.00106 21.1402 4 20.9668V13.7087C4 14.4283 4.40573 14.8725 5.47299 15.37L11.9912 18.6215Z"
                                          fill="currentColor"/>

                                    <path fill-rule="evenodd"
                                          clip-rule="evenodd"
                                          d="M8.89526 2H15.0695C17.7773 2 19.9735 3.06605 20 5.79337V20.9668C19.9989 21.1374 19.9565 21.3051 19.8765 21.4554C19.7479 21.7007 19.5259 21.8827 19.2615 21.9598C18.997 22.0368 18.7128 22.0023 18.4741 21.8641L11.9912 18.6215L5.47299 15.3701C4.40573 14.8726 4 14.4284 4 13.7088V5.79337C4 3.06605 6.19625 2 8.89526 2Z"
                                          fill="currentColor"/>

                                </svg>

                            </i>

                            <span class="item-name">{{ __('Asset') }}</span>

                            <i class="right-icon">

                                <svg class="icon-18"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="18"
                                     fill="none"
                                     viewBox="0 0 24 24"
                                     stroke="currentColor">

                                    <path stroke-linecap="round"
                                          stroke-linejoin="round"
                                          stroke-width="2"
                                          d="M9 5l7 7-7 7"/>

                                </svg>

                            </i>

                        </a>


                        <ul class="sub-nav collapse {{ $assetActive ? 'show' : '' }}"
                            id="sidebar-asset"
                            data-bs-parent="#sidebar-menu">


                            {{-- ASSET VIEW --}}
                            @if(auth()->user()->hasPermission('asset.view'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('assets.index') || request()->routeIs('assets.show') || request()->routeIs('assets.edit') ? 'active' : '' }}"
                                       href="{{ route('assets.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <span class="item-name">{{ __('View') }}</span>

                                    </a>

                                </li>

                            @endif


                            {{-- ASSET IMPORT --}}
                            @if(auth()->user()->hasPermission('asset.import'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('assets.import*') ? 'active' : '' }}"
                                       href="{{ route('assets.import') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <span class="item-name">{{ __('Import') }}</span>

                                    </a>

                                </li>

                                {{-- UPLOAD FOTO MASSAL (izin sama dengan import) --}}
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('assets.photo-upload*') ? 'active' : '' }}"
                                       href="{{ route('assets.photo-upload') }}">
                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor">
                                                <circle cx="12" cy="12" r="8" fill="currentColor"/>
                                            </svg>
                                        </i>
                                        <span class="item-name">{{ __('Upload Foto') }}</span>
                                    </a>
                                </li>

                            @endif

                            {{-- PERMINTAAN ASET (tampil bila approval aset aktif atau sudah ada permintaan) --}}
                            @php
                                $menuUser = auth()->user();
                                $menuAssetRequestOn = (bool) $menuUser->company?->requiresAssetApproval()
                                    || \App\Models\AssetRequest::query()->where('company_id', $menuUser->company_id)->exists();
                                // Hanya permintaan di cakupan cabang / PT user (sama dengan daftar Permintaan Aset).
                                $menuAssetRequestBranches = \App\Support\BranchAccess::accessibleBranchIds($menuUser);
                                $menuPendingAssetRequests = $menuAssetRequestOn && $menuUser->hasPermission('asset.request_approve')
                                    ? \App\Models\AssetRequest::query()->where('company_id', $menuUser->company_id)->pending()->where('requested_by', '!=', $menuUser->id)
                                        ->when($menuAssetRequestBranches !== null, fn ($q) => $q->whereIn('branch_id', $menuAssetRequestBranches))
                                        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('approval_steps')->whereColumn('approval_steps.approvable_id', 'asset_requests.id')->where('approval_steps.approvable_type', (new \App\Models\AssetRequest())->getMorphClass()))
                                        ->count()
                                    : 0;
                            @endphp
                            @if($menuAssetRequestOn && ($menuUser->hasPermission('asset.request') || $menuUser->hasPermission('asset.request_approve') || $menuUser->hasPermission('asset.create')))
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('asset-requests.*') ? 'active' : '' }}" href="{{ route('asset-requests.index', $menuPendingAssetRequests ? ['status' => 'pending'] : []) }}">
                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg>
                                        </i>
                                        <span class="item-name">{{ __('Permintaan Aset') }}</span>
                                        @if($menuPendingAssetRequests)<span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $menuPendingAssetRequests }}</span>@endif
                                    </a>
                                </li>
                            @endif

                            {{-- PENGHAPUSAN ASET --}}
                            @if(auth()->user()->hasPermission('asset.dispose') || auth()->user()->hasPermission('asset.dispose_approve'))
                                @php
                                    // Badge: pengajuan penghapusan yang menunggu keputusan (hanya untuk penyetuju).
                                    $menuPendingDisposal = auth()->user()->hasPermission('asset.dispose_approve')
                                        ? \App\Models\AssetDisposalRequest::query()->where('company_id', auth()->user()->company_id)->pending()->where('requested_by', '!=', auth()->id())
                                            // Pengajuan berjenjang punya penyetuju sendiri (lihat menu Persetujuan Saya).
                                            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('approval_steps')->whereColumn('approval_steps.approvable_id', 'asset_disposal_requests.id')->where('approval_steps.approvable_type', (new \App\Models\AssetDisposalRequest())->getMorphClass()))
                                            ->count()
                                        : 0;
                                @endphp

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('assets.disposals.*') ? 'active' : '' }}"
                                       href="{{ $menuPendingDisposal ? route('assets.disposals.requests') : route('assets.disposals.index') }}">

                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor">
                                                <circle cx="12" cy="12" r="8" fill="currentColor"/>
                                            </svg>
                                        </i>

                                        <span class="item-name">{{ __('Penghapusan') }}</span>
                                        @if($menuPendingDisposal)<span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $menuPendingDisposal }}</span>@endif

                                    </a>

                                </li>

                            @endif

                            {{-- AUDIT FISIK ASET --}}
                            @if(auth()->user()->hasPermission('asset_audit.view') || auth()->user()->hasPermission('asset_audit.scan'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('asset-audits.*') ? 'active' : '' }}"
                                       href="{{ route('asset-audits.index') }}">

                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor">
                                                <circle cx="12" cy="12" r="8" fill="currentColor"/>
                                            </svg>
                                        </i>

                                        <span class="item-name">{{ __('Audit Fisik') }}</span>

                                    </a>

                                </li>

                            @endif
                            {{-- =================================================
                                 MY ASSETS
                            ================================================== --}}
                            @if(auth()->user()->hasPermission('asset.my'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('my-assets.*') ? 'active' : '' }}"
                                       href="{{ route('my-assets.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">A</i>

                                        <span class="item-name">
                                            {{ __('My Assets') }}
                                        </span>

                                    </a>

                                </li>

                            @endif

                            {{-- BERITA ACARA SERAH TERIMA (fitur handover_document) --}}
                            @php
                                $menuBastOn = \App\Support\PlanFeatures::has((int) auth()->user()->company_id, \App\Support\PlanFeatures::HANDOVER_DOCUMENT);
                                $menuBastPending = $menuBastOn ? app(\App\Services\Asset\HandoverService::class)->pendingCountFor(auth()->user()) : 0;
                            @endphp
                            @if($menuBastOn)
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('handovers.*') ? 'active' : '' }}" href="{{ route('handovers.index') }}">
                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg>
                                        </i>
                                        <i class="sidenav-mini-icon">B</i>
                                        <span class="item-name">{{ __('Berita Acara (BAST)') }}</span>
                                        @if($menuBastPending)<span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $menuBastPending }}</span>@endif
                                    </a>
                                </li>
                            @endif

                            {{-- KONFIRMASI PEKERJAAN (pelapor mengecek hasil perbaikan) --}}
                            @php
                                $menuConfirmUser = auth()->user();
                                $menuConfirmOn = \App\Support\PlanFeatures::has((int) $menuConfirmUser->company_id, \App\Support\PlanFeatures::MAINTENANCE_CONFIRMATION);
                                $menuConfirmPending = $menuConfirmOn ? app(\App\Services\Maintenance\MaintenanceConfirmationService::class)->pendingCountFor($menuConfirmUser) : 0;
                            @endphp
                            @if($menuConfirmOn && ($menuConfirmPending || ($menuConfirmUser->hasPermission('asset.my') && $menuConfirmUser->company?->maintenance_requires_confirmation)))
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('maintenance.confirmations.*') ? 'active' : '' }}" href="{{ route('maintenance.confirmations.index') }}">
                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg>
                                        </i>
                                        <i class="sidenav-mini-icon">K</i>
                                        <span class="item-name">{{ __('Konfirmasi Pekerjaan') }}</span>
                                        @if($menuConfirmPending)<span class="badge rounded-pill bg-warning text-dark ms-auto">{{ $menuConfirmPending }}</span>@endif
                                    </a>
                                </li>
                            @endif
                        </ul>

                    </li>

                @endif


                {{-- =================================================
                     MAINTENANCE
                ================================================== --}}
                @php
                    $menuChecklist = auth()->user()->hasPermission('maintenance.checklist')
                        && \App\Support\PlanFeatures::has((int) auth()->user()->company_id, \App\Support\PlanFeatures::MAINTENANCE_CHECKLIST);
                @endphp
                @if(
                    auth()->user()->hasPermission('maintenance.view') ||
                    auth()->user()->hasPermission('maintenance.history') ||
                    $menuChecklist
                )

                    @php
                        $maintenanceActive =
                            request()->routeIs('maintenance.requests.*') ||
                            request()->routeIs('maintenance.history') ||
                            request()->routeIs('checklists.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $maintenanceActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-maintenance"
                           role="button"
                           aria-expanded="{{ $maintenanceActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-maintenance">

                            <i class="icon">

                                <svg class="icon-20"
                                     width="20"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     xmlns="http://www.w3.org/2000/svg">

                                    <path d="M21.73 18.27L16.56 13.1C17.09 12.19 17.39 11.12 17.39 9.98C17.39 6.67 14.72 4 11.41 4C10.34 4 9.33 4.28 8.46 4.77L12.12 8.43L10.43 10.12L6.77 6.46C6.28 7.33 6 8.34 6 9.41C6 12.72 8.67 15.39 11.98 15.39C13.12 15.39 14.19 15.09 15.1 14.56L20.27 19.73C20.66 20.12 21.29 20.12 21.68 19.73C22.07 19.34 22.07 18.66 21.73 18.27Z"
                                          fill="currentColor"/>

                                    <path opacity="0.4"
                                          d="M5.5 18.5C5.5 19.3284 4.82843 20 4 20C3.17157 20 2.5 19.3284 2.5 18.5C2.5 17.6716 3.17157 17 3.5 18.5C3.5 17.6716 4.17157 17 5 17C5.82843 17 6.5 17.6716 6.5 18.5Z"
                                          fill="currentColor"/>

                                </svg>

                            </i>

                            <span class="item-name">
                                {{ __('Maintenance') }}
                            </span>

                            <i class="right-icon">

                                <svg class="icon-18"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="18"
                                     fill="none"
                                     viewBox="0 0 24 24"
                                     stroke="currentColor">

                                    <path stroke-linecap="round"
                                          stroke-linejoin="round"
                                          stroke-width="2"
                                          d="M9 5l7 7-7 7"/>

                                </svg>

                            </i>

                        </a>


                        <ul class="sub-nav collapse {{ $maintenanceActive ? 'show' : '' }}"
                            id="sidebar-maintenance"
                            data-bs-parent="#sidebar-menu">


                            {{-- =================================================
                                 MAINTENANCE REQUESTS
                            ================================================== --}}
                            @if(auth()->user()->hasPermission('maintenance.view'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('maintenance.requests.*') ? 'active' : '' }}"
                                       href="{{ route('maintenance.requests.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">R</i>

                                        <span class="item-name">
                                            {{ __('Maintenance Requests') }}
                                        </span>

                                    </a>

                                </li>

                            @endif

                            {{-- =================================================
                                 MAINTENANCE HISTORY
                            ================================================== --}}
                            @if(auth()->user()->hasPermission('maintenance.history'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('maintenance.history') ? 'active' : '' }}"
                                       href="{{ route('maintenance.history') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">H</i>

                                        <span class="item-name">
                                            {{ __('Maintenance History') }}
                                        </span>

                                    </a>

                                </li>

                            @endif

                            {{-- TEMPLATE CHECKLIST (fitur paket) --}}
                            @if($menuChecklist)
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('checklists.*') ? 'active' : '' }}" href="{{ route('checklists.index') }}">
                                        <i class="icon">
                                            <svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg>
                                        </i>
                                        <i class="sidenav-mini-icon">C</i>
                                        <span class="item-name">{{ __('Template Checklist') }}</span>
                                    </a>
                                </li>
                            @endif


                        </ul>

                    </li>

                @endif


                {{-- =================================================
                     HISTORY
                ================================================== --}}
                @if(auth()->user()->hasPermission('history.view') || auth()->user()->isAdministrator())

                    @php
                        $historyActive = request()->routeIs('import.history*')
                            || request()->routeIs('audit-trail.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $historyActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-history"
                           role="button"
                           aria-expanded="{{ $historyActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-history">

                            <i class="icon">

                                <svg class="icon-20"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="20"
                                     viewBox="0 0 24 24"
                                     fill="none">

                                    <path d="M2 5C2 4.44772 2.44772 4 3 4H8.66667H21C21.5523 4 22 4.44772 22 5V8H15.3333H8.66667H2V5Z"
                                          fill="currentColor"
                                          stroke="currentColor"/>

                                    <path d="M6 8H2V11M6 8V20M6 8H14M6 20H3C2.44772 20 2 19.5523 2 19V11M6 20H14M14 8H22V11M14 8V20M14 20H21C21.5523 20 22 19.5523 22 19V11M2 11H22M2 14H22M2 17H22M10 8V20M18 8V20"
                                          stroke="currentColor"/>

                                </svg>

                            </i>

                            <span class="item-name">{{ __('History') }}</span>

                            <i class="right-icon">

                                <svg class="icon-18"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="18"
                                     fill="none"
                                     viewBox="0 0 24 24"
                                     stroke="currentColor">

                                    <path stroke-linecap="round"
                                          stroke-linejoin="round"
                                          stroke-width="2"
                                          d="M9 5l7 7-7 7"/>

                                </svg>

                            </i>

                        </a>


                        <ul class="sub-nav collapse {{ $historyActive ? 'show' : '' }}"
                            id="sidebar-history"
                            data-bs-parent="#sidebar-menu">

                            <li class="nav-item">

                                <a class="nav-link {{ request()->routeIs('import.history*') ? 'active' : '' }}"
                                   href="{{ route('import.history') }}">

                                    <i class="icon">

                                        <svg class="icon-10"
                                             xmlns="http://www.w3.org/2000/svg"
                                             width="10"
                                             viewBox="0 0 24 24"
                                             fill="currentColor">

                                            <circle cx="12"
                                                    cy="12"
                                                    r="8"
                                                    fill="currentColor"/>

                                        </svg>

                                    </i>

                                    <i class="sidenav-mini-icon">D</i>

                                    <span class="item-name">{{ __('Import') }}</span>

                                </a>

                            </li>

                            {{-- AUDIT TRAIL (khusus Administrator) --}}
                            @if(auth()->user()->isCompanyAdmin())

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('audit-trail.*') ? 'active' : '' }}"
                                       href="{{ route('audit-trail.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">A</i>

                                        <span class="item-name">{{ __('Audit Trail') }}</span>

                                    </a>

                                </li>

                            @endif

                        </ul>

                    </li>

                @endif


                {{-- =================================================
                    SUBSCRIPTION
                ================================================== --}}
                @if(
                    auth()->user()->hasPermission('subscription.view') ||
                    auth()->user()->hasPermission('subscription.create') ||
                    auth()->user()->hasPermission('subscription.history') ||
                    auth()->user()->hasPermission('subscription.usage')
                )

                    @php
                        $subscriptionActive = request()->routeIs('subscription.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $subscriptionActive ? 'active' : '' }}"
                        data-bs-toggle="collapse"
                        href="#sidebar-subscription"
                        role="button"
                        aria-expanded="{{ $subscriptionActive ? 'true' : 'false' }}"
                        aria-controls="sidebar-subscription">

                            <i class="icon">
                                <svg class="icon-20"
                                    width="20"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    xmlns="http://www.w3.org/2000/svg">

                                    <path d="M3 7.5C3 6.67157 3.67157 6 4.5 6H19.5C20.3284 6 21 6.67157 21 7.5V18.5C21 19.3284 20.3284 20 19.5 20H4.5C3.67157 20 3 19.3284 3 18.5V7.5Z"
                                        fill="currentColor"/>

                                    <path opacity="0.4"
                                        d="M3 8V5.5C3 4.67157 3.67157 4 4.5 4H17.5C18.3284 4 19 4.67157 19 4.5V6H4.5C3.67157 6 3 6.67157 3 7.5V8Z"
                                        fill="currentColor"/>

                                    <path d="M16 13C16 12.4477 16.4477 12 17 12H21V16H17C16.4477 16 16 15.5523 16 15V13Z"
                                        fill="currentColor"/>

                                </svg>
                            </i>

                            <span class="item-name">{{ __('Subscription') }}</span>

                            <i class="right-icon">
                                <svg class="icon-18"
                                    xmlns="http://www.w3.org/2000/svg"
                                    width="18"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor">

                                    <path stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M9 5l7 7-7 7"/>
                                </svg>
                            </i>

                        </a>

                        <ul class="sub-nav collapse {{ $subscriptionActive ? 'show' : '' }}"
                            id="sidebar-subscription"
                            data-bs-parent="#sidebar-menu">

                            {{-- =================================================
                                SUBSCRIBE
                            ================================================== --}}
                            @if(
                                auth()->user()->hasPermission('subscription.view') ||
                                auth()->user()->hasPermission('subscription.create')
                            )

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('subscription.index') ? 'active' : '' }}"
                                    href="{{ route('subscription.index') }}">

                                        <i class="icon">
                                            <svg class="icon-10"
                                                xmlns="http://www.w3.org/2000/svg"
                                                width="10"
                                                viewBox="0 0 24 24"
                                                fill="currentColor">
                                                <circle cx="12" cy="12" r="8"/>
                                            </svg>
                                        </i>

                                        <i class="sidenav-mini-icon">S</i>

                                        <span class="item-name">{{ __('Subscribe') }}</span>

                                    </a>

                                </li>

                            @endif

                            {{-- =================================================
                                USAGE & LIMITS
                            ================================================== --}}
                            @if(auth()->user()->hasPermission('subscription.usage'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('subscription.usage') ? 'active' : '' }}"
                                    href="{{ route('subscription.usage') }}">

                                        <i class="icon">
                                            <svg class="icon-10"
                                                xmlns="http://www.w3.org/2000/svg"
                                                width="10"
                                                viewBox="0 0 24 24"
                                                fill="currentColor">
                                                <circle cx="12" cy="12" r="8"/>
                                            </svg>
                                        </i>

                                        <i class="sidenav-mini-icon">U</i>

                                        <span class="item-name">{{ __('Usage & Limits') }}</span>

                                    </a>

                                </li>

                            @endif

                            {{-- =================================================
                                SUBSCRIPTION HISTORY
                            ================================================== --}}
                            @if(auth()->user()->hasPermission('subscription.history'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('subscription.history') ? 'active' : '' }}"
                                    href="{{ route('subscription.history') }}">

                                        <i class="icon">
                                            <svg class="icon-10"
                                                xmlns="http://www.w3.org/2000/svg"
                                                width="10"
                                                viewBox="0 0 24 24"
                                                fill="currentColor">
                                                <circle cx="12" cy="12" r="8"/>
                                            </svg>
                                        </i>

                                        <i class="sidenav-mini-icon">H</i>

                                        <span class="item-name">{{ __('History & Billing') }}</span>

                                    </a>

                                </li>

                            @endif

                        </ul>

                    </li>

                @endif



                <li>
                    <hr class="hr-horizontal">
                </li>


                {{-- =================================================
                     MASTER
                ================================================== --}}
                <li class="nav-item static-item">

                    <a class="nav-link static-item disabled"
                       href="#"
                       tabindex="-1">

                        <span class="default-icon">{{ __('Master') }}</span>
                        <span class="mini-icon">-</span>

                    </a>

                </li>


                {{-- CABANG & MUTASI ASET --}}
                @if(
                    auth()->user()->hasPermission('branch.view') ||
                    auth()->user()->hasPermission('branch.transfer') ||
                    auth()->user()->hasPermission('branch.receive')
                )
                    @php
                        $branchActive = request()->routeIs('branches.*') || request()->routeIs('branch-transfers.*');
                        $pendingIn = \App\Support\BranchAccess::scopeBranches(\App\Models\BranchTransfer::query()
                            ->where('company_id', auth()->user()->company_id)
                            ->where('status', 'sent'), null, 'to_branch_id')
                            ->count();
                    @endphp
                    <li class="nav-item">
                        <a class="nav-link {{ $branchActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-branch"
                           role="button"
                           aria-expanded="{{ $branchActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-branch">
                            <i class="icon">
                                <svg class="icon-20" width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path opacity="0.4" d="M12 2L3 7V9H21V7L12 2Z" fill="currentColor"/>
                                    <path d="M5 11V18M9.5 11V18M14.5 11V18M19 11V18M3 21H21" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                </svg>
                            </i>
                            <span class="item-name">{{ __('Cabang') }}</span>
                            @if($pendingIn > 0)<span class="badge rounded-pill bg-danger ms-auto me-2">{{ $pendingIn }}</span>@endif
                            <i class="right-icon">
                                <svg class="icon-18" xmlns="http://www.w3.org/2000/svg" width="18" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                </svg>
                            </i>
                        </a>
                        <ul class="sub-nav collapse {{ $branchActive ? 'show' : '' }}" id="sidebar-branch" data-bs-parent="#sidebar-menu">
                            @if(auth()->user()->hasPermission('branch.view'))
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}">
                                        <i class="icon"><svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg></i>
                                        <span class="item-name">{{ __('Daftar Cabang') }}</span>
                                    </a>
                                </li>
                            @endif
                            @if(auth()->user()->hasPermission('branch.transfer') || auth()->user()->hasPermission('branch.receive'))
                                <li class="nav-item">
                                    <a class="nav-link {{ request()->routeIs('branch-transfers.*') ? 'active' : '' }}" href="{{ route('branch-transfers.index') }}">
                                        <i class="icon"><svg class="icon-10" xmlns="http://www.w3.org/2000/svg" width="10" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="8" fill="currentColor"/></svg></i>
                                        <span class="item-name">{{ __('Mutasi Aset') }}</span>
                                        @if($pendingIn > 0)<span class="badge rounded-pill bg-danger ms-auto">{{ $pendingIn }}</span>@endif
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </li>
                @endif


                {{-- PROFIL PERUSAHAAN (khusus Administrator Kantor Pusat) --}}
                @if(auth()->user()->isCompanyAdmin())
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('company.*') ? 'active' : '' }}"
                       aria-current="{{ request()->routeIs('company.*') ? 'page' : 'false' }}"
                       href="{{ route('company.edit') }}">
                        <i class="icon">
                            <svg class="icon-20" width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4" d="M3 21H21M5 21V7L13 3V21M19 21V11L13 8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M9 9V9.01M9 12V12.01M9 15V15.01M9 18V18.01" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            </svg>
                        </i>
                        <span class="item-name">{{ __('Profil Perusahaan') }}</span>
                    </a>
                </li>
                @endif


                {{-- =================================================
                     ROLE
                ================================================== --}}
                @if(auth()->user()->hasPermission('role.view'))

                    @php
                        $roleActive = request()->routeIs('roles.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $roleActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-role"
                           role="button"
                           aria-expanded="{{ $roleActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-role">

                            <i class="icon">

                                <svg class="icon-20"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="20"
                                     viewBox="0 0 24 24"
                                     fill="none">

                                    <path d="M2 5C2 4.44772 2.44772 3 4 3H8.66667H21C21.5523 3 22 3.44772 22 4V8H15.3333H8.66667H2V5Z"
                                          fill="currentColor"
                                          stroke="currentColor"/>

                                    <path d="M6 8H2V11M6 8V20M6 8H3C2.44772 20 2 19.5523 2 19V11M6 20H14M14 8H22V11M14 8V20M14 20H21C21.5523 20 22 19.5523 22 19V11M2 11H22M2 14H22M2 17H22M10 8V20M18 8V20"
                                          stroke="currentColor"/>

                                </svg>

                            </i>

                            <span class="item-name">{{ __('Role') }}</span>

                            <i class="right-icon">

                                <svg class="icon-18"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="18"
                                     fill="none"
                                     viewBox="0 0 24 24"
                                     stroke="currentColor">

                                    <path stroke-linecap="round"
                                          stroke-linejoin="round"
                                          stroke-width="2"
                                          d="M9 5l7 7-7 7"/>

                                </svg>

                            </i>

                        </a>


                        <ul class="sub-nav collapse {{ $roleActive ? 'show' : '' }}"
                            id="sidebar-role"
                            data-bs-parent="#sidebar-menu">

                            <li class="nav-item">

                                <a class="nav-link {{ request()->routeIs('roles.index') ? 'active' : '' }}"
                                   href="{{ route('roles.index') }}">

                                    <i class="icon">

                                        <svg class="icon-10"
                                             xmlns="http://www.w3.org/2000/svg"
                                             width="10"
                                             viewBox="0 0 24 24"
                                             fill="currentColor">

                                            <circle cx="12"
                                                    cy="12"
                                                    r="8"
                                                    fill="currentColor"/>

                                        </svg>

                                    </i>

                                    <i class="sidenav-mini-icon">D</i>

                                    <span class="item-name">{{ __('View') }}</span>

                                </a>

                            </li>

                        </ul>

                    </li>

                @endif


                {{-- =================================================
                     USERS
                ================================================== --}}
                @if(auth()->user()->hasPermission('user.view'))

                    @php
                        $userActive = request()->routeIs('users.*');
                    @endphp

                    <li class="nav-item">

                        <a class="nav-link {{ $userActive ? 'active' : '' }}"
                           data-bs-toggle="collapse"
                           href="#sidebar-users"
                           role="button"
                           aria-expanded="{{ $userActive ? 'true' : 'false' }}"
                           aria-controls="sidebar-users">

                            <i class="icon">

                                <svg class="icon-20"
                                     width="20"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     xmlns="http://www.w3.org/2000/svg">

                                    <path d="M11.9488 14.54C8.49884 14.54 5.58789 15.1038 5.58789 17.2795C5.58789 19.4562 8.51765 20.0001 11.9488 20.0001C15.3988 20.0001 18.3098 19.4364 18.3098 17.2606C18.3098 15.084 15.38 14.54 11.9488 14.54Z"
                                          fill="currentColor"/>

                                    <path opacity="0.4"
                                          d="M11.949 12.467C14.2851 12.467 16.1583 10.5831 16.1583 8.23351C16.1583 5.88306 14.2851 4 11.949 4C9.61293 4 7.73975 5.88306 7.73975 8.23351C7.73975 10.5831 9.61293 12.467 11.949 12.467Z"
                                          fill="currentColor"/>

                                </svg>

                            </i>

                            <span class="item-name">{{ __('Users') }}</span>

                            <i class="right-icon">

                                <svg class="icon-18"
                                     xmlns="http://www.w3.org/2000/svg"
                                     width="18"
                                     fill="none"
                                     viewBox="0 0 24 24"
                                     stroke="currentColor">

                                    <path stroke-linecap="round"
                                          stroke-linejoin="round"
                                          stroke-width="2"
                                          d="M9 5l7 7-7 7"/>

                                </svg>

                            </i>

                        </a>


                        <ul class="sub-nav collapse {{ $userActive ? 'show' : '' }}"
                            id="sidebar-users"
                            data-bs-parent="#sidebar-menu">


                            {{-- USERS VIEW --}}
                            @if(auth()->user()->hasPermission('user.view'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('users.index') ? 'active' : '' }}"
                                       href="{{ route('users.index') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <i class="sidenav-mini-icon">D</i>

                                        <span class="item-name">{{ __('View') }}</span>

                                    </a>

                                </li>

                            @endif


                            {{-- USERS IMPORT --}}
                            @if(auth()->user()->hasPermission('user.import'))

                                <li class="nav-item">

                                    <a class="nav-link {{ request()->routeIs('users.import*') ? 'active' : '' }}"
                                       href="{{ route('users.import') }}">

                                        <i class="icon">

                                            <svg class="icon-10"
                                                 xmlns="http://www.w3.org/2000/svg"
                                                 width="10"
                                                 viewBox="0 0 24 24"
                                                 fill="currentColor">

                                                <circle cx="12"
                                                        cy="12"
                                                        r="8"
                                                        fill="currentColor"/>

                                            </svg>

                                        </i>

                                        <span class="item-name">{{ __('Import') }}</span>

                                    </a>

                                </li>

                            @endif

                        </ul>

                    </li>

                @endif


                {{-- =================================================
                     STRUKTUR ORGANISASI (fitur paket)
                ================================================== --}}
                @if(auth()->user()->hasPermission('user.organization') && \App\Support\PlanFeatures::has((int) auth()->user()->company_id, \App\Support\PlanFeatures::ORG_STRUCTURE))
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('organization.*') ? 'active' : '' }}"
                           aria-current="{{ request()->routeIs('organization.*') ? 'page' : 'false' }}"
                           href="{{ route('organization.index') }}">
                            <i class="icon">
                                <svg class="icon-20" width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <rect x="9" y="2.75" width="6" height="5" rx="1.5" stroke="currentColor" stroke-width="1.5"/>
                                    <rect opacity="0.4" x="2.75" y="16.25" width="6" height="5" rx="1.5" stroke="currentColor" stroke-width="1.5"/>
                                    <rect opacity="0.4" x="15.25" y="16.25" width="6" height="5" rx="1.5" stroke="currentColor" stroke-width="1.5"/>
                                    <path d="M12 7.75V12M5.75 16.25V12H18.25V16.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </i>
                            <span class="item-name">{{ __('Struktur Organisasi') }}</span>
                        </a>
                    </li>
                @endif


            </ul>

        </div>

    </div>


    {{-- =====================================================
         SIDEBAR FOOTER
    ====================================================== --}}
    <div class="sidebar-footer"></div>

</aside>