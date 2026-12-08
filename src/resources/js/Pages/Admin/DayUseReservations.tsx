import { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import { CalendarDays, Edit, Plus, Search, X } from "lucide-react";
import AdminLayout from "../../Components/Admin/Layout";
import AdminPagination, {
    useAdminPagination,
} from "../../Components/Admin/Pagination";

interface Member {
    id: number;
    nickname: string;
    phone?: string | null;
}

interface Reservation {
    id: number;
    reservationCode: string;
    memberId: number | null;
    memberLabel?: string | null;
    guestName: string;
    guestPhone?: string | null;
    useDate: string;
    plan: "morning" | "afternoon" | "full_day";
    status: "confirmed" | "cancelled" | "noshow";
    paymentStatus: "unpaid" | "paid" | "refunded";
    note?: string | null;
}

const planLabels = {
    morning: "午前（9:00〜12:00）",
    afternoon: "午後（13:00〜16:00）",
    full_day: "1日（9:00〜16:00）",
};

const statusLabels = {
    confirmed: "確定",
    cancelled: "キャンセル",
    noshow: "ドタキャン",
};

const paymentStatusLabels = {
    unpaid: "未払い",
    paid: "支払済",
    refunded: "返金",
};

export default function DayUseReservations({
    reservations,
    members,
}: {
    reservations: Reservation[];
    members: Member[];
}) {
    const [query, setQuery] = useState("");
    const [status, setStatus] = useState("all");
    const [paymentStatus, setPaymentStatus] = useState("all");
    const [plan, setPlan] = useState("all");
    const [dateFrom, setDateFrom] = useState("");
    const [dateTo, setDateTo] = useState("");
    const [editing, setEditing] = useState<Reservation | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [form, setForm] = useState({
        member_db_id: "",
        guest_name: "",
        guest_phone: "",
        use_date: "",
        plan: "morning" as Reservation["plan"],
        status: "confirmed" as Reservation["status"],
        payment_status: "unpaid" as Reservation["paymentStatus"],
        note: "",
    });

    const filtered = useMemo(
        () =>
            reservations.filter((item) => {
                const haystack =
                    `${item.reservationCode} ${item.guestName} ${item.guestPhone ?? ""} ${item.memberLabel ?? ""}`.toLowerCase();
                return (
                    (!query || haystack.includes(query.toLowerCase())) &&
                    (status === "all" || item.status === status) &&
                    (paymentStatus === "all" ||
                        item.paymentStatus === paymentStatus) &&
                    (plan === "all" || item.plan === plan) &&
                    (!dateFrom || item.useDate >= dateFrom) &&
                    (!dateTo || item.useDate <= dateTo)
                );
            }),
        [reservations, query, status, paymentStatus, plan, dateFrom, dateTo],
    );
    const pagination = useAdminPagination(filtered);

    const openNew = () => {
        setEditing(null);
        setForm({
            member_db_id: "",
            guest_name: "",
            guest_phone: "",
            use_date: new Date().toISOString().slice(0, 10),
            plan: "morning",
            status: "confirmed",
            payment_status: "unpaid",
            note: "",
        });
        setErrors({});
        setIsOpen(true);
    };

    const openEdit = (item: Reservation) => {
        setEditing(item);
        setForm({
            member_db_id: item.memberId ? String(item.memberId) : "",
            guest_name: item.guestName,
            guest_phone: item.guestPhone ?? "",
            use_date: item.useDate,
            plan: item.plan,
            status: item.status,
            payment_status: item.paymentStatus,
            note: item.note ?? "",
        });
        setErrors({});
        setIsOpen(true);
    };

    const save = () => {
        const url = editing
            ? `/admin/day-use/reservations/${editing.id}`
            : "/admin/day-use/reservations";
        const options = {
            preserveScroll: true,
            onSuccess: () => setIsOpen(false),
            onError: (validationErrors: Record<string, string>) =>
                setErrors(validationErrors),
        };
        const payload = {
            ...form,
            member_db_id: form.member_db_id
                ? Number(form.member_db_id)
                : null,
            guest_name: form.guest_name.trim() || null,
            guest_phone: form.guest_phone.trim() || null,
            note: form.note.trim() || null,
        };

        if (editing) router.patch(url, payload, options);
        else router.post(url, payload, options);
    };

    const updateStatus = (item: Reservation, nextStatus: Reservation["status"]) => {
        router.patch(
            `/admin/day-use/reservations/${item.id}/status`,
            { status: nextStatus },
            { preserveScroll: true },
        );
    };

    const updatePaymentStatus = (
        item: Reservation,
        nextStatus: Reservation["paymentStatus"],
    ) => {
        router.patch(
            `/admin/day-use/reservations/${item.id}/payment-status`,
            { payment_status: nextStatus },
            { preserveScroll: true },
        );
    };

    return (
        <AdminLayout currentPage="day-use-reservations" title="時間貸し管理">
            <div className="mx-auto max-w-7xl space-y-5">
                <header className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                        <CalendarDays className="h-5 w-5 text-[#0a2105]" />
                        <div>
                            <h2 className="text-base font-medium text-gray-900">
                                時間貸し予約一覧
                            </h2>
                            <p className="text-xs text-gray-500">
                                全{reservations.length}件
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={openNew}
                        className="flex items-center gap-2 rounded-lg bg-[#0a2105] px-4 py-2.5 text-sm text-white"
                    >
                        <Plus className="h-4 w-4" />
                        新規登録
                    </button>
                </header>

                <section className="grid gap-3 rounded-xl border border-gray-200 bg-white p-4 md:grid-cols-7">
                    <label className="block md:col-span-2">
                        <span className="mb-1 block text-xs font-medium text-gray-600">
                            予約番号・会員名・電話番号
                        </span>
                        <span className="relative block">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                            <input
                                type="search"
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                                placeholder="検索キーワードを入力"
                                className="w-full rounded-lg border border-gray-300 py-2 pl-9 pr-3 text-sm"
                            />
                        </span>
                    </label>
                    <label className="block">
                        <span className="mb-1 block text-xs font-medium text-gray-600">
                            利用日（開始）
                        </span>
                        <input
                            type="date"
                            value={dateFrom}
                            onChange={(event) =>
                                setDateFrom(event.target.value)
                            }
                            className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label className="block">
                        <span className="mb-1 block text-xs font-medium text-gray-600">
                            利用日（終了）
                        </span>
                        <input
                            type="date"
                            value={dateTo}
                            onChange={(event) =>
                                setDateTo(event.target.value)
                            }
                            className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label className="block">
                        <span className="mb-1 block text-xs font-medium text-gray-600">
                            プラン
                        </span>
                        <select
                            value={plan}
                            onChange={(event) => setPlan(event.target.value)}
                            className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        >
                            <option value="all">すべて</option>
                            {Object.entries(planLabels).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    <label className="block">
                        <span className="mb-1 block text-xs font-medium text-gray-600">
                            ステータス
                        </span>
                        <select
                            value={status}
                            onChange={(event) =>
                                setStatus(event.target.value)
                            }
                            className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        >
                            <option value="all">すべて</option>
                            {Object.entries(statusLabels).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                    <label className="block">
                        <span className="mb-1 block text-xs font-medium text-gray-600">
                            支払い状況
                        </span>
                        <select
                            value={paymentStatus}
                            onChange={(event) =>
                                setPaymentStatus(event.target.value)
                            }
                            className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        >
                            <option value="all">すべて</option>
                            {Object.entries(paymentStatusLabels).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                </section>

                <section className="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <div className="overflow-x-auto">
                        <table className="w-full">
                            <thead className="border-b border-gray-200 bg-gray-50">
                                <tr>
                                    {[
                                        "予約番号",
                                        "利用日",
                                        "プラン",
                                        "会員／利用者",
                                        "電話番号",
                                        "ステータス",
                                        "支払い状況",
                                        "操作",
                                    ].map((heading) => (
                                        <th
                                            key={heading}
                                            className="px-4 py-3 text-left text-xs text-gray-500"
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {pagination.pageItems.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="border-b border-gray-100"
                                    >
                                        <td className="px-4 py-3 text-xs text-gray-500">
                                            {item.reservationCode}
                                        </td>
                                        <td className="px-4 py-3 text-sm">
                                            {item.useDate}
                                        </td>
                                        <td className="px-4 py-3 text-sm">
                                            {planLabels[item.plan]}
                                        </td>
                                        <td className="px-4 py-3 text-sm">
                                            {item.guestName}
                                            {item.memberId && (
                                                <span className="ml-1 text-xs text-[#2c976c]">
                                                    会員
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-gray-600">
                                            {item.guestPhone || "−"}
                                        </td>
                                        <td className="px-4 py-3">
                                            <select
                                                value={item.status}
                                                onChange={(event) =>
                                                    updateStatus(
                                                        item,
                                                        event.target
                                                            .value as Reservation["status"],
                                                    )
                                                }
                                                className="rounded border border-gray-300 bg-white px-2 py-1 text-xs"
                                            >
                                                {Object.entries(statusLabels).map(
                                                    ([value, label]) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </td>
                                        <td className="px-4 py-3">
                                            <select
                                                value={item.paymentStatus}
                                                onChange={(event) =>
                                                    updatePaymentStatus(
                                                        item,
                                                        event.target
                                                            .value as Reservation["paymentStatus"],
                                                    )
                                                }
                                                className="rounded border border-gray-300 bg-white px-2 py-1 text-xs"
                                            >
                                                {Object.entries(paymentStatusLabels).map(
                                                    ([value, label]) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </td>
                                        <td className="px-4 py-3">
                                            <button
                                                type="button"
                                                onClick={() => openEdit(item)}
                                                className="rounded p-2 text-gray-500 hover:bg-gray-100"
                                            >
                                                <Edit className="h-4 w-4" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                                {filtered.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-6 py-8 text-center text-sm text-gray-400"
                                        >
                                            該当する予約はありません
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <AdminPagination
                        currentPage={pagination.currentPage}
                        totalItems={filtered.length}
                        onPageChange={pagination.setCurrentPage}
                    />
                </section>
            </div>

            {isOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
                    onClick={() => setIsOpen(false)}
                >
                    <div
                        className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <header className="flex items-center justify-between border-b border-gray-200 px-6 py-4">
                            <h3 className="text-base font-medium">
                                {editing
                                    ? "時間貸し予約を編集"
                                    : "時間貸し予約を新規登録"}
                            </h3>
                            <button
                                type="button"
                                onClick={() => setIsOpen(false)}
                            >
                                <X className="h-4 w-4 text-gray-400" />
                            </button>
                        </header>
                        <div className="grid gap-4 p-6 md:grid-cols-2">
                            {Object.values(errors)[0] && (
                                <p className="md:col-span-2 rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                                    {Object.values(errors)[0]}
                                </p>
                            )}
                            <label className="block md:col-span-2">
                                <span className="mb-1 block text-xs text-gray-600">
                                    会員
                                </span>
                                <select
                                    value={form.member_db_id}
                                    onChange={(event) => {
                                        const member = members.find(
                                            (entry) =>
                                                entry.id ===
                                                Number(event.target.value),
                                        );
                                        setForm((current) => ({
                                            ...current,
                                            member_db_id: event.target.value,
                                            guest_name:
                                                member?.nickname ??
                                                current.guest_name,
                                            guest_phone:
                                                member?.phone ??
                                                current.guest_phone,
                                        }));
                                    }}
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                >
                                    <option value="">未登録・代理入力</option>
                                    {members.map((member) => (
                                        <option
                                            key={member.id}
                                            value={member.id}
                                        >
                                            {member.nickname}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    利用者名
                                </span>
                                <input
                                    value={form.guest_name}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            guest_name: event.target.value,
                                        })
                                    }
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    電話番号
                                </span>
                                <input
                                    value={form.guest_phone}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            guest_phone: event.target.value,
                                        })
                                    }
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    利用日
                                </span>
                                <input
                                    type="date"
                                    value={form.use_date}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            use_date: event.target.value,
                                        })
                                    }
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    プラン
                                </span>
                                <select
                                    value={form.plan}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            plan: event.target
                                                .value as Reservation["plan"],
                                        })
                                    }
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                >
                                    {Object.entries(planLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    ステータス
                                </span>
                                <select
                                    value={form.status}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            status: event.target
                                                .value as Reservation["status"],
                                        })
                                    }
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                >
                                    {Object.entries(statusLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    支払い状況
                                </span>
                                <select
                                    value={form.payment_status}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            payment_status: event.target
                                                .value as Reservation["paymentStatus"],
                                        })
                                    }
                                    className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                >
                                    {Object.entries(paymentStatusLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="block md:col-span-2">
                                <span className="mb-1 block text-xs text-gray-600">
                                    備考
                                </span>
                                <textarea
                                    rows={3}
                                    value={form.note}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            note: event.target.value,
                                        })
                                    }
                                    className="w-full resize-none rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                />
                            </label>
                        </div>
                        <footer className="flex justify-end gap-3 border-t border-gray-200 px-6 py-4">
                            <button
                                type="button"
                                onClick={() => setIsOpen(false)}
                                className="rounded-lg border border-gray-300 px-4 py-2 text-sm"
                            >
                                キャンセル
                            </button>
                            <button
                                type="button"
                                onClick={save}
                                className="rounded-lg bg-[#0a2105] px-4 py-2 text-sm text-white"
                            >
                                保存
                            </button>
                        </footer>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
