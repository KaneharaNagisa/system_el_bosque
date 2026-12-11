import { useState } from "react";
import { router } from "@inertiajs/react";
import { Save, Snowflake, Ticket, WalletCards } from "lucide-react";
import AdminLayout from "../../Components/Admin/Layout";

interface Setting {
    morningTicketCount: number;
    afternoonTicketCount: number;
    fullDayTicketCount: number;
    ticketUnitPrice: number;
    winterStartMonth: number;
    winterEndMonth: number;
}

export default function DayUseSetting({
    setting,
}: {
    setting: Setting;
}) {
    const [form, setForm] = useState({
        morning_ticket_count: setting.morningTicketCount,
        afternoon_ticket_count: setting.afternoonTicketCount,
        full_day_ticket_count: setting.fullDayTicketCount,
        ticket_unit_price: setting.ticketUnitPrice,
        winter_start_month: setting.winterStartMonth,
        winter_end_month: setting.winterEndMonth,
    });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState("");

    const save = () => {
        setSaving(true);
        setError("");
        router.patch("/admin/master/day-use/pricing", form, {
            preserveScroll: true,
            onError: (errors) =>
                setError(Object.values(errors)[0] ?? "保存に失敗しました。"),
            onFinish: () => setSaving(false),
        });
    };

    return (
        <AdminLayout currentPage="day-use-pricing" title="時間貸し料金設定">
            <div className="mx-auto max-w-4xl space-y-6">
                <header className="flex items-center justify-between border-b border-gray-200 pb-4">
                    <div className="flex items-center gap-3">
                        <WalletCards className="h-5 w-5 text-[#0a2105]" />
                        <div>
                            <h2 className="text-base font-medium text-gray-900">
                                時間貸し料金
                            </h2>
                            <p className="text-xs text-gray-500">
                                各プランに必要な回数券枚数と1枚あたりの単価を設定します
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={save}
                        disabled={saving}
                        className="flex items-center gap-2 rounded-lg bg-[#0a2105] px-4 py-2.5 text-sm text-white disabled:opacity-50"
                    >
                        <Save className="h-4 w-4" />
                        {saving ? "保存中..." : "設定を保存"}
                    </button>
                </header>

                {error && (
                    <p
                        role="alert"
                        className="border-l-4 border-red-500 bg-red-50 px-4 py-3 text-sm text-red-700"
                    >
                        {error}
                    </p>
                )}

                <section className="grid gap-5 rounded-xl border border-gray-200 bg-white p-6 md:grid-cols-3">
                    {[
                        ["morning_ticket_count", "午前プラン", "9:00〜12:00"],
                        ["afternoon_ticket_count", "午後プラン", "13:00〜16:00"],
                        ["full_day_ticket_count", "1日プラン", "9:00〜16:00"],
                    ].map(([key, label, time]) => (
                        <label key={key} className="block">
                            <span className="block text-sm font-medium text-gray-800">
                                {label}
                            </span>
                            <span className="text-xs text-gray-500">{time}</span>
                            <div className="relative mt-2">
                                <input
                                    type="number"
                                    min="1"
                                    step="1"
                                    value={
                                        form[
                                            key as keyof typeof form
                                        ]
                                    }
                                    onChange={(event) =>
                                        setForm((current) => ({
                                            ...current,
                                            [key]: Math.max(
                                                1,
                                                Number(event.target.value),
                                            ),
                                        }))
                                    }
                                    className="w-full rounded-lg border border-gray-300 py-2.5 pl-3 pr-8 text-right text-sm"
                                />
                                <span className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-500">
                                    枚
                                </span>
                            </div>
                        </label>
                    ))}
                </section>

                <section className="rounded-xl border border-gray-200 bg-white p-6">
                    <div className="mb-4 flex items-center gap-2">
                        <Ticket className="h-4 w-4 text-gray-500" />
                        <h3 className="text-sm font-semibold text-gray-900">
                            回数券
                        </h3>
                    </div>
                    <label className="block max-w-sm">
                        <span className="block text-sm font-medium text-gray-800">
                            回数券1枚あたりの単価
                        </span>
                        <div className="relative mt-2">
                            <span className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">
                                ¥
                            </span>
                            <input
                                type="text"
                                inputMode="numeric"
                                pattern="[0-9]*"
                                min="0"
                                step="100"
                                value={form.ticket_unit_price}
                                onChange={(event) => {
                                    const sanitized = event.target.value.replace(/[^0-9]/g, "");
                                    setForm((current) => ({
                                        ...current,
                                        ticket_unit_price: Math.max(
                                            0,
                                            sanitized === "" ? 0 : Number(sanitized),
                                        ),
                                    }))
                                }}
                                className="w-full rounded-lg border border-gray-300 py-2.5 pl-8 pr-3 text-right text-sm"
                            />
                        </div>
                        <span className="mt-2 block text-xs text-gray-500">
                            6枚綴りの販売価格は単価×6枚です。初期設定は2,000円×6枚＝12,000円です。
                        </span>
                    </label>
                </section>

                <section className="rounded-xl border border-gray-200 bg-white p-6">
                    <div className="mb-4 flex items-center gap-2">
                        <Snowflake className="h-4 w-4 text-gray-500" />
                        <h3 className="text-sm font-semibold text-gray-900">
                            冬季休業期間
                        </h3>
                    </div>
                    <p className="mb-4 text-xs text-gray-500">
                        設定した期間は時間貸し予約を停止し、公開画面に冬季休業を表示します。
                    </p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <label className="block">
                            <span className="block text-sm font-medium text-gray-800">
                                開始月
                            </span>
                            <select
                                value={form.winter_start_month}
                                onChange={(event) =>
                                    setForm((current) => ({
                                        ...current,
                                        winter_start_month: Number(
                                            event.target.value,
                                        ),
                                    }))
                                }
                                className="mt-2 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"
                            >
                                {Array.from(
                                    { length: 12 },
                                    (_, index) => index + 1,
                                ).map((month) => (
                                    <option key={month} value={month}>
                                        {month}月
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block">
                            <span className="block text-sm font-medium text-gray-800">
                                終了月
                            </span>
                            <select
                                value={form.winter_end_month}
                                onChange={(event) =>
                                    setForm((current) => ({
                                        ...current,
                                        winter_end_month: Number(
                                            event.target.value,
                                        ),
                                    }))
                                }
                                className="mt-2 w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm"
                            >
                                {Array.from(
                                    { length: 12 },
                                    (_, index) => index + 1,
                                ).map((month) => (
                                    <option key={month} value={month}>
                                        {month}月
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
