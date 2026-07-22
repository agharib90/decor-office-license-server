@extends('layouts.vendor')

@section('title', 'لوحة التحكم')

@push('styles')
    <style>
        .dashboard-stack {
            display: grid;
            gap: 22px;
        }

        .dashboard-card {
            position: relative;
            overflow: hidden;
            transition: transform .18s ease, box-shadow .18s ease;
        }

        a.dashboard-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 18px 42px rgba(15, 23, 42, .09);
        }

        .dashboard-card::after {
            position: absolute;
            inset: 0 0 auto;
            height: 4px;
            background: #2563eb;
            content: "";
        }

        .dashboard-card.installations::after {
            background: #7c3aed;
        }

        .dashboard-card.events::after {
            background: #ea580c;
        }

        .dashboard-card .summary-row {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
            margin-top: 12px;
        }

        .dashboard-card .summary-value {
            font-size: 34px;
            line-height: 1;
        }

        .metric-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 18px;
        }

        .metric-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            padding: 6px 10px;
            background: #f8fafc;
            color: #475467;
            font-size: 12px;
            font-weight: 700;
        }

        .metric-chip b {
            color: #18212f;
        }

        .metric-chip.warning {
            border-color: #fedf89;
            background: #fffaeb;
            color: #b54708;
        }

        .metric-chip.danger {
            border-color: #fecaca;
            background: #fef2f2;
            color: #b42318;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr);
            gap: 18px;
        }

        .status-list {
            display: grid;
            gap: 10px;
        }

        .status-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            border-bottom: 1px solid #edf0f4;
            padding: 11px 0;
        }

        .status-row:last-child {
            border-bottom: 0;
            padding-bottom: 0;
        }

        .status-row:first-child {
            padding-top: 0;
        }

        .status-row strong {
            font-size: 18px;
        }

        .event-main {
            display: grid;
            gap: 5px;
        }

        .event-title {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .event-link {
            display: block;
            border-radius: 10px;
            padding: 4px;
        }

        .event-link:hover {
            background: #f8fafc;
        }

        .event-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 14px;
            color: #667085;
            font-size: 12px;
        }

        .event-message {
            color: #344054;
            line-height: 1.6;
        }

        .dashboard-empty {
            border: 1px dashed #d6dce5;
            border-radius: 14px;
            padding: 28px;
            color: #667085;
            text-align: center;
        }

        @media (max-width: 900px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
@endpush

@section('content')
    @php
        $eventLabels = [
            'activation.succeeded' => 'تفعيل ناجح',
            'activation.failed' => 'فشل التفعيل',
            'heartbeat.succeeded' => 'Heartbeat ناجح',
            'heartbeat.failed' => 'فشل Heartbeat',
            'deactivation.succeeded' => 'إلغاء تفعيل ناجح',
            'deactivation.failed' => 'فشل إلغاء التفعيل',
            'installation.created' => 'إضافة تثبيت',
            'installation.disabled' => 'تعطيل تثبيت',
            'installation.reactivated' => 'إعادة تفعيل تثبيت',
            'installation.revoked' => 'إلغاء تثبيت نهائي',
            'customer.created' => 'إنشاء عميل',
            'customer.updated' => 'تحديث عميل',
            'customer.suspended' => 'تعليق عميل',
            'customer.reactivated' => 'إعادة تفعيل عميل',
            'license.created' => 'إنشاء ترخيص',
            'license.updated' => 'تحديث ترخيص',
            'license.suspended' => 'تعليق ترخيص',
            'license.reactivated' => 'إعادة تفعيل ترخيص',
        ];

        $eventLink = static function ($event): ?string {
            if ($event->installation !== null) {
                return route(
                    'vendor.installations.show',
                    $event->installation,
                );
            }

            if ($event->license !== null) {
                return route(
                    'vendor.licenses.show',
                    $event->license,
                );
            }

            if ($event->customer !== null) {
                return route(
                    'vendor.customers.show',
                    $event->customer,
                );
            }

            return null;
        };
    @endphp

    <div class="dashboard-stack">
        <section class="page-heading">
            <div>
                <h1>لوحة إدارة التراخيص</h1>
                <p>
                    ملخص مباشر لحالة العملاء والرخص والتثبيتات،
                    مع أحدث نشاط صادر من البوابة وواجهات API.
                </p>
            </div>
        </section>

        <section class="grid grid-4">
            <a
                class="card stat dashboard-card"
                href="{{ route('vendor.customers.index') }}"
            >
                <span>إدارة العملاء</span>
                <div class="summary-row">
                    <strong class="summary-value">
                        {{ number_format($customerStats['total']) }}
                    </strong>
                    <span class="muted">إجمالي العملاء</span>
                </div>
                <div class="metric-chips">
                    <span class="metric-chip">
                        نشط
                        <b>{{ number_format($customerStats['active']) }}</b>
                    </span>
                    <span class="metric-chip danger">
                        موقوف
                        <b>{{ number_format($customerStats['suspended']) }}</b>
                    </span>
                </div>
            </a>

            <a
                class="card stat dashboard-card"
                href="{{ route('vendor.licenses.index') }}"
            >
                <span>إصدار وإدارة الرخص</span>
                <div class="summary-row">
                    <strong class="summary-value">
                        {{ number_format($licenseStats['total']) }}
                    </strong>
                    <span class="muted">إجمالي الرخص</span>
                </div>
                <div class="metric-chips">
                    <span class="metric-chip">
                        نشطة
                        <b>{{ number_format($licenseStats['active']) }}</b>
                    </span>
                    <span class="metric-chip warning">
                        Grace
                        <b>{{ number_format($licenseStats['grace']) }}</b>
                    </span>
                    <span class="metric-chip">
                        قراءة فقط
                        <b>{{ number_format($licenseStats['read_only']) }}</b>
                    </span>
                </div>
            </a>

            <a
                class="card stat dashboard-card installations"
                href="{{ route('vendor.licenses.index') }}"
            >
                <span>متابعة التثبيتات</span>
                <div class="summary-row">
                    <strong class="summary-value">
                        {{ number_format($installationStats['total']) }}
                    </strong>
                    <span class="muted">إجمالي التثبيتات</span>
                </div>
                <div class="metric-chips">
                    <span class="metric-chip">
                        نشط
                        <b>{{ number_format($installationStats['active']) }}</b>
                    </span>
                    <span class="metric-chip danger">
                        Offline
                        <b>{{ number_format($installationStats['offline']) }}</b>
                    </span>
                </div>
            </a>

            <article class="card stat dashboard-card events">
                <span>المراجعة والتنبيهات</span>
                <div class="summary-row">
                    <strong class="summary-value">
                        {{ number_format($recentFailureCount) }}
                    </strong>
                    <span class="muted">فشل خلال آخر 24 ساعة</span>
                </div>
                <div class="metric-chips">
                    <span class="metric-chip">
                        أحداث معروضة
                        <b>{{ number_format($recentEvents->count()) }}</b>
                    </span>
                </div>
            </article>
        </section>

        <section class="dashboard-grid">
            <article class="card card-body">
                <div class="section-heading">
                    <div>
                        <h2>أحدث سجل للأحداث</h2>
                        <span class="muted">
                            آخر عمليات التفعيل والـHeartbeat والإلغاء.
                        </span>
                    </div>
                </div>

                @forelse ($recentEvents as $event)
                    @php($link = $eventLink($event))

                    @if ($link !== null)
                        <a class="event-link" href="{{ $link }}">
                    @endif

                    <div class="timeline-item">
                        <div class="event-main">
                            <div class="event-title">
                                <strong>
                                    {{ $eventLabels[$event->event_type] ?? $event->event_type }}
                                </strong>

                                <span @class([
                                    'badge',
                                    'badge-active' => $event->outcome === \App\Models\LicenseEvent::OUTCOME_SUCCESS,
                                    'badge-suspended' => $event->outcome === \App\Models\LicenseEvent::OUTCOME_FAILURE,
                                    'badge-expired' => $event->outcome === \App\Models\LicenseEvent::OUTCOME_INFO,
                                ])>
                                    @switch($event->outcome)
                                        @case(\App\Models\LicenseEvent::OUTCOME_SUCCESS)
                                            ناجح
                                            @break
                                        @case(\App\Models\LicenseEvent::OUTCOME_FAILURE)
                                            فشل
                                            @break
                                        @default
                                            معلومات
                                    @endswitch
                                </span>
                            </div>

                            <div class="event-message">
                                {{ $event->message ?: 'تم تسجيل الحدث دون رسالة تفصيلية.' }}
                            </div>

                            <div class="event-meta">
                                <span>
                                    {{ $event->occurred_at?->format('Y-m-d H:i') ?? '—' }}
                                </span>

                                @if ($event->customer !== null)
                                    <span>
                                        العميل: {{ $event->customer->name }}
                                    </span>
                                @endif

                                @if ($event->installation !== null)
                                    <span>
                                        الجهاز:
                                        {{ $event->installation->machine_name ?: 'غير مسمى' }}
                                    </span>
                                @endif

                                <span>المصدر: {{ strtoupper($event->source) }}</span>
                            </div>
                        </div>
                    </div>

                    @if ($link !== null)
                        </a>
                    @endif
                @empty
                    <div class="dashboard-empty">
                        لا توجد أحداث مسجلة حتى الآن.
                    </div>
                @endforelse
            </article>

            <div class="grid">
                <article class="card card-body">
                    <div class="section-heading">
                        <h2>حالات الرخص</h2>
                        <a
                            class="muted"
                            href="{{ route('vendor.licenses.index') }}"
                        >
                            عرض الرخص
                        </a>
                    </div>

                    <div class="status-list">
                        <div class="status-row">
                            <span>نشطة</span>
                            <strong>{{ number_format($licenseStats['active']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>تجريبية</span>
                            <strong>{{ number_format($licenseStats['trial']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>فترة سماح</span>
                            <strong>{{ number_format($licenseStats['grace']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>قراءة فقط</span>
                            <strong>{{ number_format($licenseStats['read_only']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>معلقة</span>
                            <strong>{{ number_format($licenseStats['suspended']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>منتهية</span>
                            <strong>{{ number_format($licenseStats['expired']) }}</strong>
                        </div>
                    </div>
                </article>

                <article class="card card-body">
                    <div class="section-heading">
                        <div>
                            <h2>حالات التثبيتات</h2>
                            <span class="muted">
                                Offline = لم تتصل خلال
                                {{ $offlineAfterHours }} ساعة.
                            </span>
                        </div>
                    </div>

                    <div class="status-list">
                        <div class="status-row">
                            <span>نشطة</span>
                            <strong>{{ number_format($installationStats['active']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>معطلة</span>
                            <strong>{{ number_format($installationStats['disabled']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>ملغاة نهائيًا</span>
                            <strong>{{ number_format($installationStats['revoked']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>منقولة</span>
                            <strong>{{ number_format($installationStats['transferred']) }}</strong>
                        </div>
                        <div class="status-row">
                            <span>لم تتصل خلال {{ $offlineAfterHours }} ساعة</span>
                            <strong>{{ number_format($installationStats['offline']) }}</strong>
                        </div>
                    </div>
                </article>
            </div>
        </section>
    </div>
@endsection
