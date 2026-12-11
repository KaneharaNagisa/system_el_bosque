import { useState, useMemo, useEffect } from "react";
import { router, usePage } from "@inertiajs/react";
import AdminLayout from "../../Components/Admin/Layout";
import SortIcon from "../../Components/Admin/SortIcon";
import type { SharedProps } from "../../types";
import AdminPagination, {
    useAdminPagination,
} from "../../Components/Admin/Pagination";
import {
    FaCreditCard,
    FaSearch,
    FaEye,
    FaTimes,
    FaUser,
    FaBed,
    FaYenSign,
    FaDog,
    FaConciergeBell,
    FaStar,
    FaEdit,
    FaCheckCircle,
    FaBan,
    FaPlus,
} from "react-icons/fa";

interface Member {
    id: number;
    nickname: string;
    email: string;
    phone?: string | null;
}

interface PriceRule {
    id: string;
    dbId: number;
    name: string;
    discountPercent: number;
    hasPeriod: boolean;
    periodStart: string;
    periodEnd: string;
    hasGuestRange: boolean;
    guestMin: number | null;
    guestMax: number | null;
    noExperienceOptions: boolean;
    noSupportPlan: boolean;
    status: "active" | "inactive";
}

interface PriceBreakdown {
    baseAmount: number;
    guestExtra: number;
    petFee: number;
    supportFee: number;
    transferSurcharge: number;
    experiencesTotal: number;
    deposit: number;
    depositRefunded?: boolean;
    depositRefundAmount?: number;
    adjustment?: number;
    adjustmentNote?: string;
    adjustmentRuleId?: string;
}

interface ExperienceItem {
    name: string;
    price: number;
    priceNote: string;
}

interface Billing {
    id: string;
    dbId: number;
    billingType: "lodging" | "day_use_ticket";
    reservationId: string;
    reservationStatus: string;
    memberId?: number | null;
    memberName: string;
    memberEmail: string;
    memberPhone: string;
    checkIn: string;
    checkOut: string;
    nights: number;
    guests: number;
    hasPet: string;
    petBreed?: string;
    supportFee: boolean;
    experiences: ExperienceItem[];
    ticketCount?: number | null;
    purchaseDate?: string | null;
    breakdown: PriceBreakdown;
    amount: number;
    status: string;
    paidAt?: string;
    dueDate: string;
    note?: string;
    createdAt: string;
}

const PET_LABELS: Record<string, string> = {
    none: "なし",
    small1: "小型犬1頭",
    small2: "小型犬2頭",
    large1: "大型犬1頭",
    large2: "大型犬2頭",
};
const BILLING_OPERATION_START_DATE = "2026-01-01";

function formatLocalDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

function petLabel(hasPet: string, breed?: string) {
    const base = PET_LABELS[hasPet] ?? hasPet;
    return hasPet === "none" ? base : `${base}${breed ? `（${breed}）` : ""}`;
}

const statusBadge = (status: string) => {
    const map: Record<string, { label: string; cls: string }> = {
        paid: { label: "支払済", cls: "bg-blue-100 text-blue-800" },
        unpaid: { label: "未払い", cls: "bg-orange-100 text-orange-800" },
        refunded: { label: "返金済", cls: "bg-gray-100 text-gray-600" },
        partial: { label: "一部支払", cls: "bg-yellow-100 text-yellow-800" },
    };
    const s = map[status] || {
        label: status,
        cls: "bg-gray-100 text-gray-600",
    };
    return (
        <span className={`px-2 py-0.5 rounded text-xs font-medium ${s.cls}`}>
            {s.label}
        </span>
    );
};

const reservationStatusBadge = (status: string) => {
    const map: Record<string, { label: string; cls: string }> = {
        confirmed: { label: "確定", cls: "bg-green-100 text-green-800" },
        cancelled: { label: "キャンセル", cls: "bg-red-100 text-red-800" },
        noshow: { label: "ドタキャン", cls: "bg-purple-100 text-purple-800" },
        pending: { label: "保留中", cls: "bg-yellow-100 text-yellow-800" },
        day_use_ticket: {
            label: "回数券購入",
            cls: "bg-purple-100 text-purple-800",
        },
    };
    const value = map[status] || {
        label: status,
        cls: "bg-gray-100 text-gray-600",
    };
    return (
        <span
            className={`px-2 py-0.5 rounded text-xs font-medium ${value.cls}`}
        >
            {value.label}
        </span>
    );
};

function Section({
    icon,
    title,
    children,
}: {
    icon: React.ReactNode;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <div className="flex items-center gap-1.5 mb-2.5">
                <span className="text-gray-400">{icon}</span>
                <h4 className="text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    {title}
                </h4>
            </div>
            {children}
        </div>
    );
}

function InfoRow({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="flex gap-3 py-1.5 border-b border-gray-50 last:border-0">
            <span className="w-32 shrink-0 text-xs text-gray-500">{label}</span>
            <span className="text-sm text-gray-900">{value}</span>
        </div>
    );
}

export default function Billing({
    billings,
    priceAdjustmentRules,
    members,
    dayUseTicketUnitPrice,
}: {
    billings: Billing[];
    priceAdjustmentRules: PriceRule[];
    members: Member[];
    dayUseTicketUnitPrice: number;
}) {
    const { dayUseEnabled } = usePage<SharedProps>().props;
    const [searchQuery, setSearchQuery] = useState("");
    const [filterStatus, setFilterStatus] = useState("all");
    const [filterReservationStatus, setFilterReservationStatus] =
        useState("all");
    const [paidFrom, setPaidFrom] = useState("");
    const [paidTo, setPaidTo] = useState("");
    const [sortColumn, setSortColumn] = useState<string | null>(null);
    const [sortOrder, setSortOrder] = useState<"asc" | "desc">("asc");
    const today = formatLocalDate(new Date());
    const hasPaidDateFilter = Boolean(paidFrom || paidTo);
    const effectivePaidFrom =
        paidFrom || (paidTo ? BILLING_OPERATION_START_DATE : "");
    const effectivePaidTo = paidTo || (paidFrom ? today : "");
    const [selected, setSelected] = useState<Billing | null>(null);
    const detailExperiencesPagination = useAdminPagination(
        selected?.experiences ?? [],
    );

    const [editStatus, setEditStatus] = useState<string>("unpaid");
    const [statusSaved, setStatusSaved] = useState(false);
    const [editAdjustment, setEditAdjustment] = useState(0);
    const [editAdjustmentType, setEditAdjustmentType] = useState<"decrease" | "increase">("decrease");
    const [editAdjustmentNote, setEditAdjustmentNote] = useState("");
    const [editAdjustmentRuleId, setEditAdjustmentRuleId] = useState("");
    const [adjustmentSaved, setAdjustmentSaved] = useState(false);
    const [isTicketModalOpen, setIsTicketModalOpen] = useState(false);
    const [ticketMemberQuery, setTicketMemberQuery] = useState("");
    const [ticketErrors, setTicketErrors] = useState<Record<string, string>>(
        {},
    );
    const [ticketForm, setTicketForm] = useState({
        member_db_id: "",
        ticket_count: "6",
        amount: String(dayUseTicketUnitPrice * 6),
        paid_at: today,
        note: "",
    });
    const ticketSelectedMember = members.find(
        (member) => member.id === Number(ticketForm.member_db_id),
    );
    const ticketMemberResults = members
        .filter((member) => {
            const query = ticketMemberQuery.trim().toLowerCase();
            return (
                !query ||
                [
                    member.nickname,
                    member.email,
                    member.phone ?? "",
                    `MBR-${String(member.id).padStart(3, "0")}`,
                ].some((value) => value.toLowerCase().includes(query))
            );
        })
        .slice(0, 15);

    // 保存後にInertiaがbillingsプロップを更新したら、モーダルのデータも同期する
    useEffect(() => {
        if (!selected) return;
        const updated = billings.find((b) => b.dbId === selected.dbId);
        if (updated && updated.amount !== selected.amount) {
            setSelected(updated);
        }
    }, [billings]);

    const filtered = useMemo(
        () =>
            billings.filter((b) => {
                const matchSearch =
                    !searchQuery ||
                    b.memberName.includes(searchQuery) ||
                    b.id.includes(searchQuery) ||
                    b.reservationId.includes(searchQuery);
                const matchStatus =
                    filterStatus === "all" || b.status === filterStatus;
                const matchReservationStatus =
                    filterReservationStatus === "all" ||
                    b.reservationStatus === filterReservationStatus;
                const matchPaidDate =
                    !hasPaidDateFilter ||
                    Boolean(
                        b.paidAt &&
                            b.paidAt >= effectivePaidFrom &&
                            b.paidAt <= effectivePaidTo,
                    );
                return (
                    matchSearch &&
                    matchStatus &&
                    matchReservationStatus &&
                    matchPaidDate
                );
            }),
        [
            billings,
            searchQuery,
            filterStatus,
            filterReservationStatus,
            hasPaidDateFilter,
            effectivePaidFrom,
            effectivePaidTo,
        ],
    );

    const getSortValue = (item: Billing, column: string | null): any => {
        if (!column) return 0;
        const columnMap: Record<string, (b: Billing) => any> = {
            memberName: (b) => b.memberName,
            checkIn: (b) => b.checkIn,
            checkOut: (b) => b.checkOut,
            amount: (b) => b.amount,
            discount: (b) => {
                const rule = b.breakdown?.adjustmentRuleId
                    ? priceAdjustmentRules.find((x) => x.id === b.breakdown?.adjustmentRuleId)
                    : null;
                return rule ? rule.discountPercent : 0;
            },
            dueDate: (b) => b.dueDate,
            paidAt: (b) => b.paidAt || "",
            reservationStatus: (b) => b.reservationStatus,
            status: (b) => b.status,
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
    }, [filtered, sortColumn, sortOrder, priceAdjustmentRules]);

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

    const periodPaidBillings = useMemo(
        () =>
            billings.filter(
                (b) =>
                    b.status === "paid" &&
                    hasPaidDateFilter &&
                    Boolean(
                        b.paidAt &&
                            b.paidAt >= effectivePaidFrom &&
                            b.paidAt <= effectivePaidTo,
                    ),
            ),
        [billings, hasPaidDateFilter, effectivePaidFrom, effectivePaidTo],
    );
    const monthlyPaymentTotals = useMemo(
        () =>
            Array.from(
                periodPaidBillings.reduce((totals, billing) => {
                    const month = billing.paidAt!.slice(0, 7);
                    totals.set(month, (totals.get(month) ?? 0) + billing.amount);
                    return totals;
                }, new Map<string, number>()),
            ).sort(([a], [b]) => a.localeCompare(b)),
        [periodPaidBillings],
    );
    const totalPaid = hasPaidDateFilter
        ? periodPaidBillings.reduce(
              (sum, billing) => sum + billing.amount,
              0,
          )
        : billings
              .filter((b) => b.status === "paid")
              .reduce((sum, b) => sum + b.amount, 0);
    const totalUnpaid = billings
        .filter(
            (b) =>
                b.status === "unpaid" &&
                !["cancelled", "noshow"].includes(b.reservationStatus),
        )
        .reduce((s, b) => s + b.amount, 0);
    const totalRefunded = billings
        .filter((b) => b.status === "refunded")
        .reduce((s, b) => s + b.amount, 0);

    const openDetail = (b: Billing) => {
        setSelected(b);
        detailExperiencesPagination.setCurrentPage(1);
        setEditStatus(b.status);
        setStatusSaved(false);
        const adj = b.breakdown?.adjustment ?? 0;
        setEditAdjustment(Math.abs(adj));
        setEditAdjustmentType(adj <= 0 ? "decrease" : "increase");
        setEditAdjustmentNote(b.breakdown?.adjustmentNote ?? "");
        setEditAdjustmentRuleId(b.breakdown?.adjustmentRuleId ?? "");
        setAdjustmentSaved(false);
    };

    const detailApplicableRules = useMemo(() => {
        if (!selected) return [];
        const rules = priceAdjustmentRules.filter((rule) => {
            if (rule.status !== "active") return false;
            if (rule.hasGuestRange) {
                if (rule.guestMin !== null && selected.guests < rule.guestMin)
                    return false;
                if (rule.guestMax !== null && selected.guests > rule.guestMax)
                    return false;
            }
            if (rule.hasPeriod && selected.checkIn) {
                if (
                    selected.checkIn < rule.periodStart ||
                    selected.checkIn > rule.periodEnd
                )
                    return false;
            }
            return true;
        });
        // 保存済みのルールが条件外でも必ずリストに含める
        const savedId = selected.breakdown?.adjustmentRuleId;
        if (savedId && !rules.find((r) => r.id === savedId)) {
            const savedRule = priceAdjustmentRules.find(
                (r) => r.id === savedId,
            );
            if (savedRule) return [...rules, savedRule];
        }
        return rules;
    }, [selected, priceAdjustmentRules]);

    const detailSelectedRule = useMemo(
        () =>
            priceAdjustmentRules.find((r) => r.id === editAdjustmentRuleId) ??
            null,
        [editAdjustmentRuleId, priceAdjustmentRules],
    );

    const handleStatusSave = () => {
        if (!selected) return;
        router.patch(
            `/admin/billing/${selected.dbId}`,
            { status: editStatus },
            {
                onSuccess: () => setStatusSaved(true),
            },
        );
    };

    const handleAdjustmentSave = () => {
        if (!selected) return;
        const finalAdjustment = editAdjustmentType === "decrease" ? -editAdjustment : editAdjustment;
        router.patch(
            `/admin/billing/${selected.dbId}/adjustment`,
            {
                adjustment: finalAdjustment,
                adjustment_note: editAdjustmentNote,
                adjustment_rule_id: editAdjustmentRuleId || null,
            },
            {
                onSuccess: () => setAdjustmentSaved(true),
            },
        );
    };

    const openTicketModal = () => {
        setTicketForm({
            member_db_id: "",
            ticket_count: "6",
            amount: String(dayUseTicketUnitPrice * 6),
            paid_at: today,
            note: "",
        });
        setTicketMemberQuery("");
        setTicketErrors({});
        setIsTicketModalOpen(true);
    };

    const saveTicketPurchase = () => {
        router.post(
            "/admin/billing/day-use-tickets",
            {
                ...ticketForm,
                member_db_id: Number(ticketForm.member_db_id),
                ticket_count: Number(ticketForm.ticket_count),
                amount: Number(ticketForm.amount),
                paid_at: ticketForm.paid_at,
                note: ticketForm.note.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setIsTicketModalOpen(false),
                onError: (errors) => setTicketErrors(errors),
            },
        );
    };

    return (
        <AdminLayout currentPage="billing" title="請求管理">
            <div className="max-w-7xl mx-auto">
                {/* ── サマリーカード ── */}
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <div className="bg-white rounded-xl border border-gray-200 p-5">
                        <p className="text-xs text-gray-500 mb-1">支払済合計</p>
                        <p className="text-2xl text-green-600">
                            ¥{totalPaid.toLocaleString()}
                        </p>
                    </div>
                    <div className="bg-white rounded-xl border border-gray-200 p-5">
                        <p className="text-xs text-gray-500 mb-1">未払い合計</p>
                        <p className="text-2xl text-orange-600">
                            ¥{totalUnpaid.toLocaleString()}
                        </p>
                    </div>
                    <div className="bg-white rounded-xl border border-gray-200 p-5">
                        <p className="text-xs text-gray-500 mb-1">返金済合計</p>
                        <p className="text-2xl text-gray-600">
                            ¥{totalRefunded.toLocaleString()}
                        </p>
                    </div>
                </div>

                {hasPaidDateFilter && (
                    <div className="bg-white rounded-xl border border-gray-200 p-5 mb-6">
                        <div className="flex flex-col gap-1 mb-4 sm:flex-row sm:items-center sm:justify-between">
                            <h2 className="text-base text-gray-900">
                                月別支払合計
                            </h2>
                            <p className="text-xs text-gray-500">
                                {effectivePaidFrom} 〜 {effectivePaidTo}
                            </p>
                        </div>
                        {monthlyPaymentTotals.length > 0 ? (
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                                {monthlyPaymentTotals.map(([month, amount]) => (
                                    <div
                                        key={month}
                                        className="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3"
                                    >
                                        <p className="text-xs text-gray-500 mb-1">
                                            {month.replace("-", "年")}月
                                        </p>
                                        <p className="text-xl text-green-600">
                                            ¥{amount.toLocaleString()}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-gray-500">
                                該当する支払データはありません。
                            </p>
                        )}
                    </div>
                )}

                {/* ── 一覧テーブル ── */}
                <div className="bg-white rounded-xl border border-gray-200">
                    <div className="px-6 py-4 border-b border-gray-200">
                        <div className="flex items-center justify-between gap-3 mb-4">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                                    <FaCreditCard className="w-4 h-4 text-purple-600" />
                                </div>
                                <div>
                                    <h2 className="text-base text-gray-900">
                                        支払一覧
                                    </h2>
                                    <p className="text-xs text-gray-500">
                                        全{billings.length}件 | 検索結果:{" "}
                                        {sorted.length}件
                                    </p>
                                </div>
                            </div>
                            {dayUseEnabled && (
                                <button
                                    type="button"
                                    onClick={openTicketModal}
                                    className="flex items-center gap-2 rounded-lg bg-[#0a2105] px-4 py-2.5 text-sm text-white hover:bg-[#071a04]"
                                >
                                    <FaPlus className="w-3.5 h-3.5" />
                                    時間貸し新規追加
                                </button>
                            )}
                        </div>
                        <div className="flex flex-col gap-3 md:flex-row">
                            <div className="relative flex-1">
                                <FaSearch className="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400" />
                                <input
                                    type="text"
                                    placeholder="会員名、請求ID、予約IDで検索"
                                    value={searchQuery}
                                    onChange={(e) => {
                                        setSearchQuery(e.target.value);
                                        pagination.setCurrentPage(1);
                                    }}
                                    className="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                />
                            </div>
                            <select
                                value={filterStatus}
                                onChange={(e) => {
                                    setFilterStatus(e.target.value);
                                    pagination.setCurrentPage(1);
                                }}
                                className="px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                            >
                                <option value="all">支払状況：すべて</option>
                                <option value="paid">支払済</option>
                                <option value="unpaid">未払い</option>
                                <option value="refunded">返金済</option>
                            </select>
                            <select
                                value={filterReservationStatus}
                                onChange={(e) => {
                                    setFilterReservationStatus(e.target.value);
                                    pagination.setCurrentPage(1);
                                }}
                                className="px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                            >
                                <option value="all">予約状況：すべて</option>
                                <option value="confirmed">確定</option>
                                <option value="cancelled">キャンセル</option>
                                <option value="noshow">ドタキャン</option>
                                <option value="pending">保留中</option>
                                <option value="day_use_ticket">
                                    回数券購入
                                </option>
                            </select>
                        </div>
                        <div className="grid grid-cols-1 gap-3 mt-3 sm:grid-cols-2">
                            <label className="text-xs text-gray-600">
                                支払日（開始日）
                                <input
                                    type="date"
                                    value={paidFrom}
                                    max={paidTo || today}
                                    onChange={(e) => {
                                        setPaidFrom(e.target.value);
                                        pagination.setCurrentPage(1);
                                    }}
                                    className="w-full mt-1 px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                />
                            </label>
                            <label className="text-xs text-gray-600">
                                支払日（終了日）
                                <input
                                    type="date"
                                    value={paidTo}
                                    min={
                                        paidFrom ||
                                        BILLING_OPERATION_START_DATE
                                    }
                                    onChange={(e) => {
                                        setPaidTo(e.target.value);
                                        pagination.setCurrentPage(1);
                                    }}
                                    className="w-full mt-1 px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                />
                            </label>
                        </div>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full">
                            <thead>
                                <tr className="border-b border-gray-100 bg-gray-50">
                                    <th className="text-left px-4 py-3 text-xs text-gray-500">
                                        請求ID
                                    </th>
                                    <th className="text-left px-4 py-3 text-xs text-gray-500">
                                        予約ID
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("memberName")}
                                        className="text-left px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center">
                                            会員名
                                            <SortIcon direction={sortColumn === "memberName" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("checkIn")}
                                        className="text-left px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center">
                                            チェックイン
                                            <SortIcon direction={sortColumn === "checkIn" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("checkOut")}
                                        className="text-left px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center">
                                            チェックアウト
                                            <SortIcon direction={sortColumn === "checkOut" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("amount")}
                                        className="text-right px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center justify-end">
                                            金額
                                            <SortIcon direction={sortColumn === "amount" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("discount")}
                                        className="text-left px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center">
                                            割引
                                            <SortIcon direction={sortColumn === "discount" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("dueDate")}
                                        className="text-left px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center">
                                            期限日
                                            <SortIcon direction={sortColumn === "dueDate" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("paidAt")}
                                        className="text-left px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center">
                                            支払日
                                            <SortIcon direction={sortColumn === "paidAt" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("reservationStatus")}
                                        className="text-center px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center justify-center">
                                            予約状況
                                            <SortIcon direction={sortColumn === "reservationStatus" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th
                                        onClick={() => handleSortClick("status")}
                                        className="text-center px-4 py-3 text-xs text-gray-500 cursor-pointer"
                                    >
                                        <div className="flex items-center justify-center">
                                            支払状況
                                            <SortIcon direction={sortColumn === "status" ? sortOrder : null} />
                                        </div>
                                    </th>
                                    <th className="text-right px-4 py-3 text-xs text-gray-500">
                                        操作
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {pagination.pageItems.map((b) => (
                                    <tr
                                        key={b.id}
                                        className="border-b border-gray-50 hover:bg-gray-50"
                                    >
                                        <td className="px-4 py-3 text-xs text-gray-500">
                                            {b.id}
                                        </td>
                                        <td className="px-4 py-3 text-xs text-gray-500">
                                            {b.reservationId}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-gray-900">
                                            {b.memberName}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-gray-600">
                                            {b.checkIn}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-gray-600">
                                            {b.checkOut || "−"}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="text-sm text-gray-900 font-medium">
                                                ¥{b.amount.toLocaleString()}
                                            </div>
                                            {b.breakdown?.depositRefunded && (
                                                <div className="text-[11px] text-green-600 whitespace-nowrap">
                                                    保証金返金後
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {b.billingType ===
                                            "day_use_ticket" ? (
                                                <span className="text-xs text-gray-300">
                                                    —
                                                </span>
                                            ) : (
                                                (() => {
                                                const rule = b.breakdown
                                                    ?.adjustmentRuleId
                                                    ? priceAdjustmentRules.find(
                                                          (p) =>
                                                              p.id ===
                                                              b.breakdown
                                                                  ?.adjustmentRuleId,
                                                      )
                                                    : null;
                                                const adj =
                                                    b.breakdown?.adjustment ??
                                                    0;
                                                if (rule) {
                                                    return (
                                                        <div className="flex items-center gap-2">
                                                            <span
                                                                title={
                                                                    rule.name
                                                                }
                                                                className="inline-flex items-center justify-center w-7 h-7 text-xs font-bold text-purple-700 bg-purple-50 border border-purple-200 rounded-full shrink-0"
                                                            >
                                                                {rule.name.slice(
                                                                    0,
                                                                    2,
                                                                )}
                                                            </span>
                                                            <div className="flex flex-col leading-tight">
                                                                <span className="text-xs font-medium text-purple-700 whitespace-nowrap">
                                                                    -
                                                                    {
                                                                        rule.discountPercent
                                                                    }
                                                                    %
                                                                </span>
                                                                <span className="text-xs text-red-500 font-medium whitespace-nowrap">
                                                                    ¥
                                                                    {Math.abs(
                                                                        adj,
                                                                    ).toLocaleString()}
                                                                    引
                                                                </span>
                                                            </div>
                                                        </div>
                                                    );
                                                }
                                                if (adj !== 0) {
                                                    return (
                                                        <div className="flex items-center gap-2">
                                                            <span
                                                                title="手動調整"
                                                                className="inline-flex items-center justify-center w-7 h-7 text-xs font-bold text-gray-600 bg-gray-100 border border-gray-200 rounded-full shrink-0"
                                                            >
                                                                手動
                                                            </span>
                                                            <span
                                                                className={`text-xs font-medium whitespace-nowrap ${adj < 0 ? "text-red-500" : "text-green-600"}`}
                                                            >
                                                                {adj < 0
                                                                    ? "−"
                                                                    : "+"}
                                                                ¥
                                                                {Math.abs(
                                                                    adj,
                                                                ).toLocaleString()}
                                                            </span>
                                                        </div>
                                                    );
                                                }
                                                return (
                                                    <span className="text-xs text-gray-300">
                                                        —
                                                    </span>
                                                );
                                                })()
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-gray-600">
                                            {b.dueDate || "−"}
                                        </td>
                                        <td className="px-4 py-3 text-sm text-gray-600">
                                            {b.paidAt || "−"}
                                        </td>
                                        <td className="px-4 py-3 text-center">
                                            {reservationStatusBadge(
                                                b.reservationStatus,
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-center">
                                            {statusBadge(b.status)}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <button
                                                onClick={() => openDetail(b)}
                                                className="p-1.5 text-gray-500 hover:text-purple-600 hover:bg-purple-50 rounded"
                                                title="詳細を見る"
                                            >
                                                <FaEye className="w-3.5 h-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <AdminPagination
                        currentPage={pagination.currentPage}
                        totalItems={filtered.length}
                        onPageChange={pagination.setCurrentPage}
                    />
                </div>
            </div>

            {dayUseEnabled && isTicketModalOpen && (
                <div
                    className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-4"
                    onClick={() => setIsTicketModalOpen(false)}
                >
                    <div
                        className="my-8 w-full max-w-xl rounded-xl bg-white"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <div className="flex items-center justify-between border-b border-gray-200 px-6 py-4">
                            <div>
                                <h3 className="text-base font-medium text-gray-900">
                                    時間貸し回数券の購入登録
                                </h3>
                                <p className="mt-1 text-xs text-gray-500">
                                    回数券を購入された会員と購入内容を入力します
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsTicketModalOpen(false)}
                                className="p-1 text-gray-400 hover:text-gray-600"
                            >
                                <FaTimes className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="space-y-5 px-6 py-5">
                            <div>
                                <label className="mb-1 block text-xs font-medium text-gray-700">
                                    購入者
                                    <span className="ml-1 text-red-500">*</span>
                                </label>
                                {ticketSelectedMember ? (
                                    <div className="flex items-center gap-3 rounded-lg border-2 border-[#0a2105] bg-[#e8f5e9] p-3">
                                        <div className="flex h-9 w-9 items-center justify-center rounded-full bg-[#0a2105] text-sm font-semibold text-white">
                                            {ticketSelectedMember.nickname.charAt(
                                                0,
                                            )}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-semibold text-[#0a2105]">
                                                {ticketSelectedMember.nickname}
                                            </p>
                                            <p className="text-xs text-gray-600">
                                                {ticketSelectedMember.email}
                                            </p>
                                            <p className="text-xs text-gray-500">
                                                {ticketSelectedMember.phone ||
                                                    "−"}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setTicketForm((current) => ({
                                                    ...current,
                                                    member_db_id: "",
                                                }));
                                                setTicketMemberQuery("");
                                            }}
                                            className="text-xs text-red-500 hover:underline"
                                        >
                                            変更
                                        </button>
                                    </div>
                                ) : (
                                    <div className="relative">
                                        <FaSearch className="absolute left-3 top-3 h-3.5 w-3.5 text-gray-400" />
                                        <input
                                            type="search"
                                            value={ticketMemberQuery}
                                            onChange={(event) =>
                                                setTicketMemberQuery(
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="ニックネーム、メール、電話番号で検索"
                                            className="w-full rounded-lg border border-gray-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:ring-2 focus:ring-[#0a2105]"
                                        />
                                        <div className="mt-2 max-h-48 overflow-y-auto rounded-lg border border-gray-200">
                                            {ticketMemberResults.length > 0 ? (
                                                ticketMemberResults.map(
                                                    (member) => (
                                                        <button
                                                            type="button"
                                                            key={member.id}
                                                            onClick={() => {
                                                                setTicketForm(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        member_db_id:
                                                                            String(
                                                                                member.id,
                                                                            ),
                                                                    }),
                                                                );
                                                                setTicketErrors(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        member_db_id:
                                                                            "",
                                                                    }),
                                                                );
                                                            }}
                                                            className="flex w-full items-center justify-between border-b border-gray-100 px-3 py-2 text-left last:border-0 hover:bg-gray-50"
                                                        >
                                                            <span>
                                                                <span className="block text-sm text-gray-900">
                                                                    {
                                                                        member.nickname
                                                                    }
                                                                </span>
                                                                <span className="block text-xs text-gray-500">
                                                                    {
                                                                        member.email
                                                                    }
                                                                </span>
                                                            </span>
                                                            <span className="text-xs text-gray-400">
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
                                            ) : (
                                                <p className="px-3 py-4 text-center text-xs text-gray-500">
                                                    該当する会員がいません
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                )}
                                {ticketErrors.member_db_id && (
                                    <p className="mt-1 text-xs text-red-600">
                                        {ticketErrors.member_db_id}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="text-xs font-medium text-gray-700">
                                    支払日
                                    <span className="ml-1 text-red-500">*</span>
                                    <input
                                        type="date"
                                        value={ticketForm.paid_at}
                                        onChange={(event) =>
                                            setTicketForm((current) => ({
                                                ...current,
                                                paid_at:
                                                    event.target.value,
                                            }))
                                        }
                                        className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal"
                                    />
                                    {ticketErrors.paid_at && (
                                        <span className="mt-1 block text-red-600">
                                            {ticketErrors.paid_at}
                                        </span>
                                    )}
                                </label>
                                <label className="text-xs font-medium text-gray-700">
                                    回数券枚数
                                    <span className="ml-1 text-red-500">*</span>
                                    <input
                                        type="text"
                                        inputMode="numeric"
                                        pattern="[0-9]*"
                                        min="1"
                                        value={ticketForm.ticket_count}
                                        onChange={(event) => {
                                            const sanitized = event.target.value.replace(/[^0-9]/g, "");
                                            const ticketCount = sanitized === "" ? 0 : sanitized;
                                            setTicketForm((current) => ({
                                                ...current,
                                                ticket_count: ticketCount,
                                                amount: String(
                                                    Number(ticketCount || 0) *
                                                        dayUseTicketUnitPrice,
                                                ),
                                            }));
                                        }}
                                        className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal"
                                    />
                                    {ticketErrors.ticket_count && (
                                        <span className="mt-1 block text-red-600">
                                            {ticketErrors.ticket_count}
                                        </span>
                                    )}
                                </label>
                                <label className="text-xs font-medium text-gray-700">
                                    合計金額
                                    <span className="ml-1 text-red-500">*</span>
                                    <input
                                        type="text"
                                        inputMode="numeric"
                                        pattern="[0-9]*"
                                        min="0"
                                        value={ticketForm.amount}
                                        onChange={(event) => {
                                            const sanitized = event.target.value.replace(/[^0-9]/g, "");
                                            setTicketForm((current) => ({
                                                ...current,
                                                amount: sanitized === "" ? "0" : sanitized,
                                            }))
                                        }}
                                        className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal"
                                    />
                                    {ticketErrors.amount && (
                                        <span className="mt-1 block text-red-600">
                                            {ticketErrors.amount}
                                        </span>
                                    )}
                                </label>
                            </div>

                            <label className="block text-xs font-medium text-gray-700">
                                備考
                                <textarea
                                    value={ticketForm.note}
                                    onChange={(event) =>
                                        setTicketForm((current) => ({
                                            ...current,
                                            note: event.target.value,
                                        }))
                                    }
                                    rows={3}
                                    maxLength={1000}
                                    className="mt-1 w-full resize-y rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal"
                                />
                            </label>
                        </div>

                        <div className="flex justify-end gap-2 border-t border-gray-200 px-6 py-4">
                            <button
                                type="button"
                                onClick={() => setIsTicketModalOpen(false)}
                                className="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50"
                            >
                                キャンセル
                            </button>
                            <button
                                type="button"
                                onClick={saveTicketPurchase}
                                className="rounded-lg bg-[#0a2105] px-4 py-2 text-sm text-white hover:bg-[#071a04]"
                            >
                                登録する
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* ════════════════════════════════════════
                詳細モーダル
            ════════════════════════════════════════ */}
            {selected && (
                <div
                    className="fixed inset-0 bg-black/50 flex items-start justify-center z-50 p-4 overflow-y-auto"
                    onClick={() => setSelected(null)}
                >
                    <div
                        className="bg-white rounded-xl w-full max-w-xl my-8"
                        onClick={(e) => e.stopPropagation()}
                    >
                        {/* ヘッダー */}
                        <div className="px-6 py-4 border-b border-gray-200 flex items-center justify-between sticky top-0 bg-white rounded-t-xl z-10">
                            <div>
                                <p className="text-xs text-gray-400 mb-0.5">
                                    請求ID: {selected.id} ／{" "}
                                    {selected.billingType === "lodging"
                                        ? `予約ID: ${selected.reservationId}`
                                        : "時間貸し回数券購入"}
                                </p>
                                <div className="flex items-center gap-2 flex-wrap">
                                    <h3 className="text-base text-gray-900">
                                        {selected.memberName}
                                    </h3>
                                    {statusBadge(selected.status)}
                                </div>
                            </div>
                            <button
                                onClick={() => setSelected(null)}
                                className="text-gray-400 hover:text-gray-600 p-1"
                            >
                                <FaTimes className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="px-6 py-5 space-y-6">
                            {/* 宿泊者情報 */}
                            <Section
                                icon={<FaUser className="w-3 h-3" />}
                                title={
                                    selected.billingType === "lodging"
                                        ? "宿泊者情報"
                                        : "購入者情報"
                                }
                            >
                                <div className="bg-gray-50 rounded-lg px-4 py-1">
                                    <InfoRow
                                        label="氏名"
                                        value={selected.memberName}
                                    />
                                    <InfoRow
                                        label="メール"
                                        value={
                                            selected.memberEmail || (
                                                <span className="text-gray-400">
                                                    −
                                                </span>
                                            )
                                        }
                                    />
                                    <InfoRow
                                        label="電話番号"
                                        value={selected.memberPhone}
                                    />
                                    <InfoRow
                                        label="請求作成日"
                                        value={selected.createdAt}
                                    />
                                </div>
                            </Section>

                            {selected.billingType === "day_use_ticket" && (
                                <Section
                                    icon={<FaCreditCard className="w-3 h-3" />}
                                    title="回数券購入内容"
                                >
                                    <div className="bg-gray-50 rounded-lg px-4 py-1">
                                        <InfoRow
                                            label="購入日"
                                            value={selected.purchaseDate ?? "−"}
                                        />
                                        <InfoRow
                                            label="購入枚数"
                                            value={`${selected.ticketCount ?? 0}枚`}
                                        />
                                        <InfoRow
                                            label="合計金額"
                                            value={`¥${selected.amount.toLocaleString()}`}
                                        />
                                        {selected.note && (
                                            <InfoRow
                                                label="備考"
                                                value={selected.note}
                                            />
                                        )}
                                    </div>
                                </Section>
                            )}

                            {/* 宿泊内容 */}
                            {selected.billingType === "lodging" && (
                            <Section
                                icon={<FaBed className="w-3 h-3" />}
                                title="宿泊内容"
                            >
                                <div className="bg-gray-50 rounded-lg px-4 py-1">
                                    <InfoRow
                                        label="チェックイン"
                                        value={selected.checkIn}
                                    />
                                    <InfoRow
                                        label="チェックアウト"
                                        value={selected.checkOut}
                                    />
                                    <InfoRow
                                        label="泊数 / 人数"
                                        value={`${selected.nights}泊 / ${selected.guests}名`}
                                    />
                                    <InfoRow
                                        label="ペット"
                                        value={petLabel(
                                            selected.hasPet,
                                            selected.petBreed,
                                        )}
                                    />
                                    <InfoRow
                                        label="滞在サポート"
                                        value={
                                            detailSelectedRule?.noSupportPlan ? (
                                                <span className="flex items-center gap-2">
                                                    <span>
                                                        {selected.supportFee
                                                            ? "あり"
                                                            : "なし"}
                                                    </span>
                                                    <span className="inline-flex items-center gap-1 text-xs text-orange-600 bg-orange-50 px-1.5 py-0.5 rounded border border-orange-200">
                                                        <FaBan className="w-2.5 h-2.5" />{" "}
                                                        選択不可
                                                    </span>
                                                </span>
                                            ) : selected.supportFee ? (
                                                "あり"
                                            ) : (
                                                "なし"
                                            )
                                        }
                                    />
                                    {selected.note && (
                                        <InfoRow
                                            label="備考"
                                            value={selected.note}
                                        />
                                    )}
                                </div>
                            </Section>
                            )}

                            {/* 体験オプション */}
                            {selected.billingType === "lodging" &&
                                Array.isArray(selected.experiences) &&
                                selected.experiences.length > 0 && (
                                    <Section
                                        icon={<FaStar className="w-3 h-3" />}
                                        title="体験オプション"
                                    >
                                        {detailSelectedRule?.noExperienceOptions && (
                                            <div className="flex items-start gap-2 px-3 py-2.5 mb-2 bg-red-50 border border-red-200 rounded-lg">
                                                <FaBan className="w-3.5 h-3.5 text-red-500 shrink-0 mt-0.5" />
                                                <p className="text-xs text-red-700">
                                                    「{detailSelectedRule.name}
                                                    」はオプション選択不可の割引です。
                                                </p>
                                            </div>
                                        )}
                                        <div className="border border-gray-200 rounded-lg overflow-hidden">
                                            <table className="w-full text-sm">
                                                <thead>
                                                    <tr className="bg-gray-50 border-b border-gray-200">
                                                        <th className="text-left px-4 py-2 text-xs text-gray-500">
                                                            オプション名
                                                        </th>
                                                        <th className="text-right px-4 py-2 text-xs text-gray-500">
                                                            料金
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {detailExperiencesPagination.pageItems.map(
                                                        (exp, i) => (
                                                            <tr
                                                                key={i}
                                                                className="border-b border-gray-100 last:border-0"
                                                            >
                                                                <td className="px-4 py-2.5 text-gray-900">
                                                                    {exp.name}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-right text-gray-700">
                                                                    ¥
                                                                    {(
                                                                        exp.price ??
                                                                        0
                                                                    ).toLocaleString()}
                                                                    <span className="text-xs text-gray-400 ml-1">
                                                                        （
                                                                        {
                                                                            exp.priceNote
                                                                        }
                                                                        ）
                                                                    </span>
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                        <AdminPagination
                                            currentPage={
                                                detailExperiencesPagination.currentPage
                                            }
                                            totalItems={
                                                selected.experiences.length
                                            }
                                            onPageChange={
                                                detailExperiencesPagination.setCurrentPage
                                            }
                                        />
                                    </Section>
                                )}

                            {/* 料金内訳 */}
                            {selected.billingType === "lodging" && (
                            <Section
                                icon={<FaYenSign className="w-3 h-3" />}
                                title="料金内訳"
                            >
                                <div className="border border-gray-200 rounded-lg overflow-hidden">
                                    <div className="divide-y divide-gray-100">
                                        <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                            <span className="text-gray-600">
                                                基本宿泊料
                                            </span>
                                            <span className="text-gray-900">
                                                ¥
                                                {(
                                                    selected.breakdown
                                                        ?.baseAmount ?? 0
                                                ).toLocaleString()}
                                            </span>
                                        </div>
                                        {selected.breakdown.guestExtra > 0 && (
                                            <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                                <span className="text-gray-600">
                                                    追加人数料金（
                                                    {selected.guests - 5}名 ×
                                                    {selected.nights}
                                                    泊）
                                                </span>
                                                <span className="text-gray-900">
                                                    ¥
                                                    {selected.breakdown.guestExtra.toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                        {selected.breakdown.petFee > 0 && (
                                            <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                                <div className="flex items-center gap-1.5 text-gray-600">
                                                    <FaDog className="w-3 h-3" />
                                                    <span>ペット料金</span>
                                                </div>
                                                <span className="text-gray-900">
                                                    ¥
                                                    {selected.breakdown.petFee.toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                        {selected.breakdown.supportFee > 0 && (
                                            <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                                <div className="flex items-center gap-1.5 text-gray-600">
                                                    <FaConciergeBell className="w-3 h-3" />
                                                    <span>滞在サポート料</span>
                                                </div>
                                                <span className="text-gray-900">
                                                    ¥
                                                    {selected.breakdown.supportFee.toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                        {selected.breakdown.transferSurcharge >
                                            0 && (
                                            <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                                <span className="text-gray-600 pl-4">
                                                    └ 送迎追加（5名以上）
                                                </span>
                                                <span className="text-gray-900">
                                                    ¥
                                                    {selected.breakdown.transferSurcharge.toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                        {selected.breakdown.experiencesTotal >
                                            0 && (
                                            <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                                <div className="flex items-center gap-1.5 text-gray-600">
                                                    <FaStar className="w-3 h-3" />
                                                    <span>
                                                        体験オプション計
                                                    </span>
                                                </div>
                                                <span className="text-gray-900">
                                                    ¥
                                                    {selected.breakdown.experiencesTotal.toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                        <div className="flex justify-between items-center px-4 py-2.5 text-sm bg-gray-50">
                                            <span className="text-gray-500">
                                                小計
                                            </span>
                                            <span className="text-gray-700">
                                                ¥
                                                {(
                                                    (selected.breakdown
                                                        ?.baseAmount ?? 0) +
                                                    (selected.breakdown
                                                        ?.guestExtra ?? 0) +
                                                    (selected.breakdown
                                                        ?.petFee ?? 0) +
                                                    (selected.breakdown
                                                        ?.supportFee ?? 0) +
                                                    (selected.breakdown
                                                        ?.transferSurcharge ??
                                                        0) +
                                                    (selected.breakdown
                                                        ?.experiencesTotal ?? 0)
                                                ).toLocaleString()}
                                            </span>
                                        </div>
                                        {(selected.breakdown.adjustment ??
                                            0) !== 0 &&
                                            (() => {
                                                const rule = selected.breakdown
                                                    .adjustmentRuleId
                                                    ? priceAdjustmentRules.find(
                                                          (p) =>
                                                              p.id ===
                                                              selected.breakdown
                                                                  .adjustmentRuleId,
                                                      )
                                                    : null;
                                                const adj =
                                                    selected.breakdown
                                                        .adjustment ?? 0;
                                                return (
                                                    <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                                        <div className="flex items-center gap-2 text-purple-700">
                                                            {rule && (
                                                                <span className="inline-flex items-center justify-center w-6 h-6 text-xs font-bold bg-purple-50 border border-purple-200 rounded-full">
                                                                    {rule.name.slice(
                                                                        0,
                                                                        2,
                                                                    )}
                                                                </span>
                                                            )}
                                                            <span>
                                                                {rule
                                                                    ? `${rule.name}（-${rule.discountPercent}%）`
                                                                    : selected
                                                                          .breakdown
                                                                          .adjustmentNote ||
                                                                      "手動調整"}
                                                            </span>
                                                        </div>
                                                        <span className="text-red-500 font-medium">
                                                            {adj < 0
                                                                ? "−"
                                                                : "+"}
                                                            ¥
                                                            {Math.abs(
                                                                adj,
                                                            ).toLocaleString()}
                                                        </span>
                                                    </div>
                                                );
                                            })()}
                                        <div className="flex justify-between items-center px-4 py-2.5 text-sm">
                                            <span className="text-gray-600">
                                                保証料
                                                <span className="ml-1.5 text-xs text-green-600 font-medium">
                                                    返金制
                                                </span>
                                            </span>
                                            <span className="text-gray-900">
                                                ¥
                                                {(
                                                    selected.breakdown
                                                        ?.deposit ?? 0
                                                ).toLocaleString()}
                                            </span>
                                        </div>
                                        {selected.breakdown
                                            ?.depositRefunded && (
                                            <div className="flex justify-between items-center px-4 py-2.5 text-sm bg-green-50">
                                                <span className="text-green-700 font-medium">
                                                    保証金返金済
                                                </span>
                                                <span className="text-green-700 font-medium">
                                                    −¥
                                                    {(
                                                        selected.breakdown
                                                            ?.depositRefundAmount ??
                                                        10000
                                                    ).toLocaleString()}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                    <div className="flex justify-between items-center px-4 py-3.5 bg-[#0a2105]">
                                        <span className="text-white text-sm font-semibold">
                                            {selected.breakdown?.depositRefunded
                                                ? "決済済金額（税込）"
                                                : "お支払い合計（税込）"}
                                        </span>
                                        <span className="text-white text-xl font-bold tracking-tight">
                                            ¥{selected.amount.toLocaleString()}
                                        </span>
                                    </div>
                                </div>
                                <p className="text-xs text-gray-400 mt-1.5">
                                    ※ お支払いはすべて来場時現金払いとなります
                                </p>
                            </Section>
                            )}

                            {/* 料金調整を変更 */}
                            {selected.billingType === "lodging" && (
                            <Section
                                icon={<FaYenSign className="w-3 h-3" />}
                                title="料金調整を変更"
                            >
                                <div className="bg-amber-50 border border-amber-200 rounded-lg p-4 space-y-3">
                                    {/* マスタルール選択 */}
                                    <div className="space-y-1.5">
                                        <p className="text-xs font-medium text-amber-700">
                                            マスタから選択
                                        </p>
                                        {detailApplicableRules.length === 0 ? (
                                            <p className="text-xs text-gray-400 italic">
                                                現在の条件（人数・日程）に該当する割引なし
                                            </p>
                                        ) : (
                                            <div className="space-y-1">
                                                {detailApplicableRules.map(
                                                    (rule) => {
                                                        const accommodationBase =
                                                            (selected.breakdown
                                                                ?.baseAmount ??
                                                                0) +
                                                            (selected.breakdown
                                                                ?.guestExtra ??
                                                                0);
                                                        const discountAmt =
                                                            Math.round(
                                                                (accommodationBase *
                                                                    rule.discountPercent) /
                                                                    100,
                                                            );
                                                        const isRuleSelected =
                                                            editAdjustmentRuleId ===
                                                            rule.id;
                                                        const hasExperiences =
                                                            Array.isArray(
                                                                selected.experiences,
                                                            ) &&
                                                            selected.experiences
                                                                .length > 0;
                                                        const blockedByOptions =
                                                            (rule.noExperienceOptions &&
                                                                hasExperiences) ||
                                                            (rule.noSupportPlan &&
                                                                selected.supportFee);
                                                        return (
                                                            <button
                                                                key={rule.id}
                                                                type="button"
                                                                // 選択済みの場合は制約違反でも解除できるようにする
                                                                disabled={
                                                                    blockedByOptions &&
                                                                    !isRuleSelected
                                                                }
                                                                onClick={() => {
                                                                    if (
                                                                        isRuleSelected
                                                                    ) {
                                                                        setEditAdjustmentRuleId(
                                                                            "",
                                                                        );
                                                                        setEditAdjustment(
                                                                            0,
                                                                        );
                                                                        setEditAdjustmentNote(
                                                                            "",
                                                                        );
                                                                    } else {
                                                                        setEditAdjustmentRuleId(
                                                                            rule.id,
                                                                        );
                                                                        setEditAdjustment(
                                                                            -discountAmt,
                                                                        );
                                                                        setEditAdjustmentNote(
                                                                            rule.name,
                                                                        );
                                                                    }
                                                                    setAdjustmentSaved(
                                                                        false,
                                                                    );
                                                                }}
                                                                title={
                                                                    blockedByOptions
                                                                        ? [
                                                                              rule.noExperienceOptions &&
                                                                              hasExperiences
                                                                                  ? "体験オプションが含まれているため要注意"
                                                                                  : "",
                                                                              rule.noSupportPlan &&
                                                                              selected.supportFee
                                                                                  ? "滞在サポートが含まれているため要注意"
                                                                                  : "",
                                                                          ]
                                                                              .filter(
                                                                                  Boolean,
                                                                              )
                                                                              .join(
                                                                                  " / ",
                                                                              )
                                                                        : undefined
                                                                }
                                                                className={`w-full flex items-center justify-between px-3 py-2 rounded border text-xs transition-all text-left ${
                                                                    isRuleSelected &&
                                                                    blockedByOptions
                                                                        ? "border-orange-400 bg-orange-50 text-orange-800 font-medium"
                                                                        : blockedByOptions
                                                                          ? "border-gray-200 bg-gray-50 text-gray-400 cursor-not-allowed opacity-60"
                                                                          : isRuleSelected
                                                                            ? "border-amber-500 bg-white text-amber-800 font-medium"
                                                                            : "border-amber-200 bg-white/70 text-gray-700 hover:border-amber-400"
                                                                }`}
                                                            >
                                                                <span className="truncate mr-1 flex items-center gap-1">
                                                                    {blockedByOptions && (
                                                                        <FaBan
                                                                            className={`w-3 h-3 shrink-0 ${
                                                                                isRuleSelected
                                                                                    ? "text-orange-500"
                                                                                    : "text-red-400"
                                                                            }`}
                                                                        />
                                                                    )}
                                                                    {rule.name}
                                                                </span>
                                                                <span
                                                                    className={`shrink-0 font-semibold ${
                                                                        isRuleSelected &&
                                                                        blockedByOptions
                                                                            ? "text-orange-600"
                                                                            : isRuleSelected
                                                                              ? "text-red-500"
                                                                              : blockedByOptions
                                                                                ? "text-gray-400"
                                                                                : "text-amber-600"
                                                                    }`}
                                                                >
                                                                    {
                                                                        rule.discountPercent
                                                                    }
                                                                    % OFF
                                                                    {isRuleSelected
                                                                        ? ` (−¥${discountAmt.toLocaleString()})`
                                                                        : ""}
                                                                </span>
                                                            </button>
                                                        );
                                                    },
                                                )}
                                            </div>
                                        )}
                                    </div>

                                    {/* 手動調整 */}
                                    <div className="space-y-1.5">
                                        <p className="text-xs font-medium text-amber-700">
                                            手動調整
                                        </p>
                                        <div className="flex items-center gap-2">
                                            <button
                                                onClick={() => {
                                                    setEditAdjustmentType("decrease");
                                                    setEditAdjustmentRuleId("");
                                                    setAdjustmentSaved(false);
                                                }}
                                                className={`px-3 py-1.5 rounded text-xs font-medium transition-colors ${
                                                    editAdjustmentType === "decrease"
                                                        ? "bg-red-100 text-red-700 border border-red-300"
                                                        : "bg-gray-100 text-gray-600 border border-gray-200 hover:bg-gray-200"
                                                }`}
                                            >
                                                割引（−）
                                            </button>
                                            <button
                                                onClick={() => {
                                                    setEditAdjustmentType("increase");
                                                    setEditAdjustmentRuleId("");
                                                    setAdjustmentSaved(false);
                                                }}
                                                className={`px-3 py-1.5 rounded text-xs font-medium transition-colors ${
                                                    editAdjustmentType === "increase"
                                                        ? "bg-green-100 text-green-700 border border-green-300"
                                                        : "bg-gray-100 text-gray-600 border border-gray-200 hover:bg-gray-200"
                                                }`}
                                            >
                                                追加料金（+）
                                            </button>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <span className="text-xs text-gray-500 shrink-0">
                                                ¥
                                            </span>
                                            <input
                                                type="text"
                                                inputMode="numeric"
                                                pattern="[0-9]*"
                                                step="500"
                                                value={
                                                    editAdjustment === 0
                                                        ? ""
                                                        : Math.abs(editAdjustment)
                                                }
                                                onChange={(e) => {
                                                    const sanitized = e.target.value.replace(/[^0-9]/g, "");
                                                    const v =
                                                        sanitized === ""
                                                            ? 0
                                                            : parseInt(
                                                                  sanitized,
                                                                  10,
                                                              );
                                                    setEditAdjustment(
                                                        isNaN(v) ? 0 : v,
                                                    );
                                                    setEditAdjustmentRuleId("");
                                                    setAdjustmentSaved(false);
                                                }}
                                                placeholder="金額を入力"
                                                className="w-full px-2 py-1.5 border border-amber-300 rounded text-sm outline-none focus:ring-1 focus:ring-amber-400 bg-white"
                                            />
                                        </div>
                                        <input
                                            type="text"
                                            value={editAdjustmentNote}
                                            onChange={(e) => {
                                                setEditAdjustmentNote(
                                                    e.target.value,
                                                );
                                                setAdjustmentSaved(false);
                                            }}
                                            placeholder="調整理由（任意）"
                                            className="w-full px-2 py-1.5 border border-amber-200 rounded text-xs outline-none focus:ring-1 focus:ring-amber-400 bg-white"
                                        />
                                    </div>

                                    {/* プレビュー */}
                                    {(detailSelectedRule || editAdjustment !== 0) && (
                                        (() => {
                                            const ruleDiscount = detailSelectedRule
                                                ? -(detailSelectedRule.discountPercent / 100) * selected.amount
                                                : 0;
                                            const manualAdjustment = editAdjustmentType === "increase" ? -editAdjustment : editAdjustment;
                                            const totalAdjustment = ruleDiscount + manualAdjustment;
                                            const isDiscount = totalAdjustment < 0;

                                            return (
                                                <>
                                                    <div className="flex justify-between text-xs border-t border-amber-200 pt-2">
                                                        <span
                                                            className={
                                                                isDiscount
                                                                    ? "text-red-500"
                                                                    : "text-green-600"
                                                            }
                                                        >
                                                            {isDiscount
                                                                ? "値引き"
                                                                : "追加料金"}
                                                        </span>
                                                        <span
                                                            className={`font-semibold ${isDiscount ? "text-red-500" : "text-green-600"}`}
                                                        >
                                                            {isDiscount ? "−" : "+"}
                                                            ¥
                                                            {Math.abs(totalAdjustment).toLocaleString()}
                                                        </span>
                                                    </div>
                                                    <div className="flex justify-between text-xs text-gray-500">
                                                        <span>調整後合計</span>
                                                        <span className="font-semibold text-gray-800">
                                                            ¥
                                                            {(
                                                                selected.amount -
                                                                (selected.breakdown.adjustment ?? 0) +
                                                                totalAdjustment
                                                            ).toLocaleString()}
                                                        </span>
                                                    </div>
                                                </>
                                            );
                                        })()
                                    )}

                                    <button
                                        onClick={handleAdjustmentSave}
                                        disabled={adjustmentSaved}
                                        className="w-full py-2.5 rounded-lg text-sm font-medium transition-colors disabled:opacity-40 disabled:cursor-not-allowed bg-[#0a2105] text-white hover:bg-[#071a04]"
                                    >
                                        {adjustmentSaved ? (
                                            <span className="flex items-center justify-center gap-1.5">
                                                <FaCheckCircle className="w-3.5 h-3.5" />{" "}
                                                保存しました
                                            </span>
                                        ) : (
                                            "料金調整を保存"
                                        )}
                                    </button>
                                </div>
                            </Section>
                            )}

                            {/* 支払情報 */}
                            <Section
                                icon={<FaCreditCard className="w-3 h-3" />}
                                title="支払情報"
                            >
                                <div className="bg-gray-50 rounded-lg px-4 py-1">
                                    <InfoRow
                                        label="現在の状態"
                                        value={statusBadge(selected.status)}
                                    />
                                    {selected.billingType === "lodging" && (
                                        <InfoRow
                                            label="支払期限"
                                            value={selected.dueDate}
                                        />
                                    )}
                                    <InfoRow
                                        label="支払日"
                                        value={
                                            selected.paidAt ?? (
                                                <span className="text-gray-400">
                                                    未払い
                                                </span>
                                            )
                                        }
                                    />
                                </div>
                            </Section>

                            {/* 支払状況を変更 */}
                            <Section
                                icon={<FaEdit className="w-3 h-3" />}
                                title="支払状況を変更"
                            >
                                <div className="bg-gray-50 rounded-lg p-4 space-y-3">
                                    <div className="flex gap-2">
                                        {(
                                            [
                                                "unpaid",
                                                "paid",
                                                "refunded",
                                            ] as const
                                        ).map((s) => {
                                            const cfg = {
                                                unpaid: {
                                                    label: "未払い",
                                                    cls: "border-orange-300 bg-orange-50 text-orange-800",
                                                },
                                                paid: {
                                                    label: "支払済",
                                                    cls: "border-blue-300 bg-blue-50 text-blue-800",
                                                },
                                                refunded: {
                                                    label: "返金済",
                                                    cls: "border-gray-300 bg-gray-100 text-gray-700",
                                                },
                                            }[s];
                                            const isActive = editStatus === s;
                                            return (
                                                <button
                                                    key={s}
                                                    onClick={() => {
                                                        setEditStatus(s);
                                                        setStatusSaved(false);
                                                    }}
                                                    className={`flex-1 py-2 text-sm font-medium rounded-lg border-2 transition-all ${
                                                        isActive
                                                            ? cfg.cls +
                                                              " ring-2 ring-offset-1 ring-current"
                                                            : "border-gray-200 bg-white text-gray-500 hover:bg-gray-50"
                                                    }`}
                                                >
                                                    {cfg.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                    <button
                                        onClick={handleStatusSave}
                                        disabled={
                                            editStatus === selected.status &&
                                            !statusSaved
                                        }
                                        className="w-full py-2.5 rounded-lg text-sm font-medium transition-colors disabled:opacity-40 disabled:cursor-not-allowed bg-[#0a2105] text-white hover:bg-[#071a04]"
                                    >
                                        {statusSaved ? (
                                            <span className="flex items-center justify-center gap-1.5">
                                                <FaCheckCircle className="w-3.5 h-3.5" />{" "}
                                                保存しました
                                            </span>
                                        ) : (
                                            "支払状況を保存"
                                        )}
                                    </button>
                                </div>
                            </Section>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
