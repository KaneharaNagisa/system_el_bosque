import { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Edit,
    Plus,
    Search,
    Trash2,
    X,
} from "lucide-react";
import AdminLayout from "../../Components/Admin/Layout";
import AdminPagination, {
    useAdminPagination,
} from "../../Components/Admin/Pagination";

interface Member {
    id: number;
    nickname: string;
    email: string;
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

const calendarWeekdays = ["日", "月", "火", "水", "木", "金", "土"];

function dayUseDateStatus(
    date: string,
    availabilities: Record<string, string>,
    bookedDates: string[],
    winterStartMonth: number,
    winterEndMonth: number,
    currentReservationDate?: string,
) {
    if (bookedDates.includes(date) && date !== currentReservationDate) {
        return "booked";
    }

    if (availabilities[date]) return availabilities[date];

    const monthNumber = Number(date.slice(5, 7));
    const isWinter =
        winterStartMonth <= winterEndMonth
            ? monthNumber >= winterStartMonth &&
              monthNumber <= winterEndMonth
            : monthNumber >= winterStartMonth || monthNumber <= winterEndMonth;

    return isWinter ? "offseason" : "available";
}

interface DayUseDatePickerProps {
    value: string;
    onChange: (date: string) => void;
    availabilities: Record<string, string>;
    bookedDates: string[];
    winterStartMonth: number;
    winterEndMonth: number;
    currentReservationDate?: string;
}

function DayUseDatePicker({
    value,
    onChange,
    availabilities,
    bookedDates,
    winterStartMonth,
    winterEndMonth,
    currentReservationDate,
}: DayUseDatePickerProps) {
    const initialDate = value ? new Date(`${value}T00:00:00`) : new Date();
    const [viewDate, setViewDate] = useState(
        () => new Date(initialDate.getFullYear(), initialDate.getMonth(), 1),
    );
    const today = new Date();
    const todayString = `${today.getFullYear()}-${String(
        today.getMonth() + 1,
    ).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;
    const year = viewDate.getFullYear();
    const month = viewDate.getMonth();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const firstDay = new Date(year, month, 1).getDay();
    const cells = [
        ...Array.from({ length: firstDay }, () => null),
        ...Array.from({ length: daysInMonth }, (_, index) => index + 1),
    ];
    while (cells.length % 7 !== 0) cells.push(null);

    return (
        <div className="overflow-hidden rounded-lg border border-gray-200 bg-white">
            <div className="flex items-center justify-between bg-[#0a2105] px-4 py-2.5">
                <button
                    type="button"
                    onClick={() =>
                        setViewDate(new Date(year, month - 1, 1))
                    }
                    className="rounded p-1 text-white/70 hover:text-white"
                >
                    <ChevronLeft className="h-4 w-4" />
                </button>
                <span className="text-sm font-semibold text-white">
                    {year}年 {month + 1}月
                </span>
                <button
                    type="button"
                    onClick={() =>
                        setViewDate(new Date(year, month + 1, 1))
                    }
                    className="rounded p-1 text-white/70 hover:text-white"
                >
                    <ChevronRight className="h-4 w-4" />
                </button>
            </div>
            <div className="grid grid-cols-7 bg-gray-50">
                {calendarWeekdays.map((weekday, index) => (
                    <div
                        key={weekday}
                        className={`py-2 text-center text-xs font-semibold ${
                            index === 0
                                ? "text-red-500"
                                : index === 6
                                  ? "text-blue-600"
                                  : "text-gray-500"
                        }`}
                    >
                        {weekday}
                    </div>
                ))}
            </div>
            <div className="grid grid-cols-7 gap-0.5 p-2">
                {cells.map((day, index) => {
                    if (!day) return <div key={`empty-${index}`} />;

                    const date = `${year}-${String(month + 1).padStart(
                        2,
                        "0",
                    )}-${String(day).padStart(2, "0")}`;
                    const status = dayUseDateStatus(
                        date,
                        availabilities,
                        bookedDates,
                        winterStartMonth,
                        winterEndMonth,
                        currentReservationDate,
                    );
                    const available =
                        status === "available" && date >= todayString;
                    const selected = value === date && available;

                    return (
                        <button
                            type="button"
                            key={date}
                            disabled={!available}
                            onClick={() => onChange(date)}
                            className={`flex min-h-11 flex-col items-center justify-center rounded text-xs ${
                                selected
                                    ? "bg-[#0a2105] font-bold text-white"
                                    : available
                                      ? "text-gray-800 hover:bg-green-50"
                                      : "cursor-not-allowed text-gray-300"
                            }`}
                            title={
                                available
                                    ? "予約可能"
                                    : status === "booked"
                                      ? "予約済み"
                                      : "予約不可"
                            }
                        >
                            <span>{day}</span>
                            <span className="text-[10px] font-bold">
                                {selected
                                    ? "選択"
                                    : status === "booked"
                                      ? "×"
                                      : !available
                                        ? "休"
                                        : "◎"}
                            </span>
                        </button>
                    );
                })}
            </div>
            <div className="flex justify-center gap-4 border-t border-gray-100 px-3 py-2 text-xs text-gray-500">
                <span className="text-green-600">◎ 予約可能</span>
                <span className="text-red-500">× 予約済み</span>
                <span className="text-gray-400">休 予約不可</span>
            </div>
        </div>
    );
}

export default function DayUseReservations({
    reservations,
    members,
    availabilities,
    bookedDates,
    dayUseSetting,
}: {
    reservations: Reservation[];
    members: Member[];
    availabilities: Record<string, string>;
    bookedDates: string[];
    dayUseSetting: {
        winterStartMonth: number;
        winterEndMonth: number;
    };
}) {
    const [query, setQuery] = useState("");
    const [status, setStatus] = useState("all");
    const [paymentStatus, setPaymentStatus] = useState("all");
    const [plan, setPlan] = useState("all");
    const [dateFrom, setDateFrom] = useState("");
    const [dateTo, setDateTo] = useState("");
    const [sortColumn, setSortColumn] = useState<string | null>(null);
    const [sortOrder, setSortOrder] = useState<"asc" | "desc">("asc");
    const [editing, setEditing] = useState<Reservation | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [memberQuery, setMemberQuery] = useState("");
    const [showMemberDrop, setShowMemberDrop] = useState(false);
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

    const getSortValue = (item: Reservation, column: string | null): any => {
        if (!column) return 0;
        const columnMap: Record<string, (r: Reservation) => any> = {
            useDate: (r) => r.useDate,
            plan: (r) => r.plan,
            memberLabel: (r) => r.memberLabel || "",
            status: (r) => r.status,
            paymentStatus: (r) => r.paymentStatus,
        };
        return columnMap[column]?.(item);
    };

    const sorted = useMemo(() => {
        if (!sortColumn) return filtered;
        const result = [...filtered];
        result.sort((a, b) => {
            const aVal = getSortValue(a, sortColumn);
            const bVal = getSortValue(b, sortColumn);
            if (aVal === null || aVal === undefined) return 1;
            if (bVal === null || bVal === undefined) return -1;
            if (typeof aVal === "string" && typeof bVal === "string") {
                return sortOrder === "asc" ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal);
            }
            if (typeof aVal === "number" && typeof bVal === "number") {
                return sortOrder === "asc" ? aVal - bVal : bVal - aVal;
            }
            return 0;
        });
        return result;
    }, [filtered, sortColumn, sortOrder]);

    const handleSortClick = (column: string) => {
        if (sortColumn === column) {
            if (sortOrder === "asc") {
                setSortOrder("desc");
            } else {
                setSortColumn(null);
            }
        } else {
            setSortColumn(column);
            setSortOrder("asc");
        }
        pagination.setCurrentPage(1);
    };

    const pagination = useAdminPagination(sorted);
    const selectedMember = members.find(
        (member) => member.id === Number(form.member_db_id),
    );
    const memberResults = members.filter((member) => {
        const normalizedQuery = memberQuery.trim().toLowerCase();
        if (!normalizedQuery) return true;

        return [
            member.nickname,
            member.email,
            member.phone ?? "",
            `MBR-${String(member.id).padStart(3, "0")}`,
        ].some((value) => value.toLowerCase().includes(normalizedQuery));
    });

    const openNew = () => {
        const today = new Date();
        const todayString = `${today.getFullYear()}-${String(
            today.getMonth() + 1,
        ).padStart(2, "0")}-${String(today.getDate()).padStart(2, "0")}`;
        const todayStatus = dayUseDateStatus(
            todayString,
            availabilities,
            bookedDates,
            dayUseSetting.winterStartMonth,
            dayUseSetting.winterEndMonth,
        );

        setEditing(null);
        setForm({
            member_db_id: "",
            guest_name: "",
            guest_phone: "",
            use_date: todayStatus === "available" ? todayString : "",
            plan: "morning",
            status: "confirmed",
            payment_status: "unpaid",
            note: "",
        });
        setMemberQuery("");
        setShowMemberDrop(false);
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
        setMemberQuery("");
        setShowMemberDrop(false);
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

    const deleteReservation = (item: Reservation) => {
        if (
            !window.confirm(
                `${item.reservationCode} を削除します。削除後は元に戻せません。`,
            )
        ) {
            return;
        }

        router.delete(`/admin/day-use/reservations/${item.id}`, {
            preserveScroll: true,
        });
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
                                    <th className="px-4 py-3 text-left text-xs text-gray-500">
                                        予約番号
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("useDate")}
                                        className="px-4 py-3 text-left text-xs cursor-pointer select-none font-medium hover:bg-gray-100"
                                    >
                                        <div className="flex items-center gap-1">
                                            利用日
                                            {sortColumn === "useDate" && (
                                                <span className="text-xs">
                                                    {sortOrder === "asc" ? "▲" : "▼"}
                                                </span>
                                            )}
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("plan")}
                                        className="px-4 py-3 text-left text-xs cursor-pointer select-none font-medium hover:bg-gray-100"
                                    >
                                        <div className="flex items-center gap-1">
                                            プラン
                                            {sortColumn === "plan" && (
                                                <span className="text-xs">
                                                    {sortOrder === "asc" ? "▲" : "▼"}
                                                </span>
                                            )}
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("memberLabel")}
                                        className="px-4 py-3 text-left text-xs cursor-pointer select-none font-medium hover:bg-gray-100"
                                    >
                                        <div className="flex items-center gap-1">
                                            会員名
                                            {sortColumn === "memberLabel" && (
                                                <span className="text-xs">
                                                    {sortOrder === "asc" ? "▲" : "▼"}
                                                </span>
                                            )}
                                        </div>
                                    </th>
                                    <th className="px-4 py-3 text-left text-xs text-gray-500">
                                        電話番号
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("status")}
                                        className="px-4 py-3 text-left text-xs cursor-pointer select-none font-medium hover:bg-gray-100"
                                    >
                                        <div className="flex items-center gap-1">
                                            ステータス
                                            {sortColumn === "status" && (
                                                <span className="text-xs">
                                                    {sortOrder === "asc" ? "▲" : "▼"}
                                                </span>
                                            )}
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("paymentStatus")}
                                        className="px-4 py-3 text-left text-xs cursor-pointer select-none font-medium hover:bg-gray-100"
                                    >
                                        <div className="flex items-center gap-1">
                                            支払い状況
                                            {sortColumn === "paymentStatus" && (
                                                <span className="text-xs">
                                                    {sortOrder === "asc" ? "▲" : "▼"}
                                                </span>
                                            )}
                                        </div>
                                    </th>
                                    <th className="px-4 py-3 text-left text-xs text-gray-500">
                                        操作
                                    </th>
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
                                            {item.memberId &&
                                            item.memberLabel ? (
                                                <a
                                                    href={`/admin/members?member_id=${item.memberId}`}
                                                    className="font-medium text-[#0a2105] underline decoration-gray-300 underline-offset-2 hover:decoration-[#0a2105]"
                                                >
                                                    {item.memberLabel}
                                                </a>
                                            ) : (
                                                "−"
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
                                            <div className="flex items-center gap-1">
                                            <button
                                                type="button"
                                                onClick={() => openEdit(item)}
                                                className="rounded p-2 text-gray-500 hover:bg-gray-100"
                                            >
                                                <Edit className="h-4 w-4" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    deleteReservation(item)
                                                }
                                                className="rounded p-2 text-red-500 hover:bg-red-50"
                                                aria-label="予約を削除"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {sorted.length === 0 && (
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
                            <section className="md:col-span-2">
                                <h4 className="mb-3 text-xs font-semibold text-gray-500">
                                    会員選択
                                    <span className="ml-1 font-normal text-red-500">
                                        *必須
                                    </span>
                                </h4>
                                {selectedMember ? (
                                    <div className="flex items-start gap-3 rounded-lg border-2 border-[#0a2105] bg-[#e8f5e9] p-3">
                                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#0a2105] text-sm font-semibold text-white">
                                            {selectedMember.nickname.charAt(0)}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-semibold text-[#0a2105]">
                                                {selectedMember.nickname}
                                            </p>
                                            <p className="mt-0.5 text-xs text-gray-600">
                                                {selectedMember.email}
                                            </p>
                                            <p className="text-xs text-gray-500">
                                                {selectedMember.phone || "−"} ／
                                                MBR-
                                                {String(
                                                    selectedMember.id,
                                                ).padStart(3, "0")}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setForm((current) => ({
                                                    ...current,
                                                    member_db_id: "",
                                                    guest_name: "",
                                                    guest_phone: "",
                                                }))
                                            }
                                            className="p-1 text-gray-400 hover:text-red-500"
                                            title="選択を解除"
                                        >
                                            <X className="h-4 w-4" />
                                        </button>
                                    </div>
                                ) : (
                                    <div className="relative">
                                        <div className="relative">
                                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                                            <input
                                                type="text"
                                                value={memberQuery}
                                                onChange={(event) => {
                                                    setMemberQuery(
                                                        event.target.value,
                                                    );
                                                    setShowMemberDrop(true);
                                                }}
                                                onFocus={() =>
                                                    setShowMemberDrop(true)
                                                }
                                                placeholder="ニックネーム・メール・電話番号・会員IDで検索"
                                                className="w-full rounded-lg border border-gray-300 py-2.5 pl-9 pr-4 text-sm outline-none focus:ring-2 focus:ring-[#0a2105]"
                                            />
                                        </div>
                                        {showMemberDrop && (
                                            <div className="absolute left-0 right-0 top-full z-20 mt-1 max-h-52 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                                                {memberResults.length ===
                                                0 ? (
                                                    <div className="px-4 py-6 text-center">
                                                        <p className="mb-2 text-sm text-gray-500">
                                                            該当する会員が見つかりません
                                                        </p>
                                                        <a
                                                            href="/admin/members"
                                                            className="text-xs text-[#0a2105] underline"
                                                        >
                                                            会員登録ページへ
                                                        </a>
                                                    </div>
                                                ) : (
                                                    memberResults.map(
                                                        (member) => (
                                                            <button
                                                                type="button"
                                                                key={member.id}
                                                                onClick={() => {
                                                                    setForm(
                                                                        (
                                                                            current,
                                                                        ) => ({
                                                                            ...current,
                                                                            member_db_id:
                                                                                String(
                                                                                    member.id,
                                                                                ),
                                                                            guest_name:
                                                                                member.nickname,
                                                                            guest_phone:
                                                                                member.phone ??
                                                                                "",
                                                                        }),
                                                                    );
                                                                    setMemberQuery(
                                                                        "",
                                                                    );
                                                                    setShowMemberDrop(
                                                                        false,
                                                                    );
                                                                }}
                                                                className="flex w-full items-center gap-3 border-b border-gray-50 px-4 py-2.5 text-left hover:bg-[#e8f5e9] last:border-0"
                                                            >
                                                                <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-200 text-xs font-semibold text-gray-600">
                                                                    {member.nickname.charAt(
                                                                        0,
                                                                    )}
                                                                </div>
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="text-sm font-medium text-gray-900">
                                                                        {
                                                                            member.nickname
                                                                        }
                                                                    </p>
                                                                    <p className="truncate text-xs text-gray-500">
                                                                        {
                                                                            member.email
                                                                        }{" "}
                                                                        ／{" "}
                                                                        {member.phone ||
                                                                            "−"}
                                                                    </p>
                                                                </div>
                                                                <span className="shrink-0 text-xs text-gray-400">
                                                                    MBR-
                                                                    {String(
                                                                        member.id,
                                                                    ).padStart(
                                                                        3,
                                                                        "0",
                                                                    )}
                                                                </span>
                                                            </button>
                                                        ),
                                                    )
                                                )}
                                            </div>
                                        )}
                                        <p className="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700">
                                            予約には会員登録が必須です。
                                            未登録のお客様は先に
                                            <a
                                                href="/admin/members"
                                                className="ml-1 font-medium underline"
                                            >
                                                会員登録
                                            </a>
                                            を行ってください。
                                        </p>
                                    </div>
                                )}
                            </section>
                            <label className="block">
                                <span className="mb-1 block text-xs text-gray-600">
                                    利用日
                                </span>
                                {editing ? (
                                    <div className="rounded-lg border border-gray-300 bg-gray-50 px-3 py-2.5 text-sm text-gray-700">
                                        {form.use_date}
                                    </div>
                                ) : (
                                    <DayUseDatePicker
                                        value={form.use_date}
                                        onChange={(useDate) =>
                                            setForm({
                                                ...form,
                                                use_date: useDate,
                                            })
                                        }
                                        availabilities={availabilities}
                                        bookedDates={bookedDates}
                                        winterStartMonth={
                                            dayUseSetting.winterStartMonth
                                        }
                                        winterEndMonth={
                                            dayUseSetting.winterEndMonth
                                        }
                                    />
                                )}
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
