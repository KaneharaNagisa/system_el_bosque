import { useState, useRef } from "react";
import axios from "axios";
import { router } from "@inertiajs/react";
import AdminLayout from "../../Components/Admin/Layout";
import AdminPagination, {
    ADMIN_PAGE_SIZE,
    useAdminPagination,
} from "../../Components/Admin/Pagination";
import {
    FaStar,
    FaPlus,
    FaEdit,
    FaTrashAlt,
    FaTimes,
    FaImage,
    FaGripLines,
} from "react-icons/fa";

interface Experience {
    id: string;
    dbId: number;
    name: string;
    description: string;
    price: number;
    priceNote: string;
    pricingType: string;
    duration?: string;
    recommendedPeople?: string;
    period?: string;
    periodStart?: string;
    periodEnd?: string;
    season?: string;
    seasonTag?: string;
    requiresReservation: boolean;
    points: string[];
    notes?: string;
    image?: string;
    popularity: number;
    isActive: boolean;
    createdAt: string;
}

const SEASON_TAGS = ["春", "夏", "秋", "冬", "通年"];

const MONTHS = [
    "01",
    "02",
    "03",
    "04",
    "05",
    "06",
    "07",
    "08",
    "09",
    "10",
    "11",
    "12",
];
const DAYS = Array.from({ length: 31 }, (_, i) =>
    String(i + 1).padStart(2, "0"),
);

/** "MM-DD" を { m, d } に分解 */
function parseMD(val: string) {
    const parts = (val ?? "").split("-");
    return { m: parts[0] ?? "", d: parts[1] ?? "" };
}
/** { m, d } を "MM-DD" に結合（片方だけ選択中でも中間状態を保持する） */
function formatMD(m: string, d: string) {
    if (!m && !d) return "";
    return `${m}-${d}`;
}
/** "MM-DD" 形式として完全かどうかを検証 */
function isValidMD(val: string) {
    return /^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/.test(val);
}

// 絶対 URL が保存されている場合もブラウザからアクセス可能な相対パスに正規化する
function toPreviewUrl(url: string): string {
    if (!url) return "";
    try {
        const parsed = new URL(url);
        return parsed.pathname + parsed.search;
    } catch {
        return url; // 既に相対パスの場合はそのまま
    }
}

const defaultForm = {
    name: "",
    description: "",
    price: 0,
    priceNote: "",
    pricingType: "per_group",
    duration: "",
    recommendedPeople: "",
    period: "",
    periodStart: "",
    periodEnd: "",
    season: "",
    seasonTag: "通年",
    requiresReservation: false,
    points: [""],
    notes: "",
    image: "",
    isActive: true,
};

export default function Experiences({
    experiences,
}: {
    experiences: Experience[];
}) {
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<Experience | null>(null);
    const [formData, setFormData] = useState(defaultForm);
    const [imagePreview, setImagePreview] = useState<string>("");
    const [isUploading, setIsUploading] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const openNew = () => {
        setEditingItem(null);
        setFormData(defaultForm);
        setImagePreview("");
        setIsEditOpen(true);
    };

    const openEdit = (item: Experience) => {
        setEditingItem(item);
        setFormData({
            name: item.name,
            description: item.description,
            price: item.price,
            priceNote: item.priceNote,
            pricingType: item.pricingType || "per_group",
            duration: item.duration || "",
            recommendedPeople: item.recommendedPeople || "",
            period: item.period || "",
            periodStart: item.periodStart || "",
            periodEnd: item.periodEnd || "",
            season: item.season || "",
            seasonTag: item.seasonTag || "通年",
            requiresReservation: item.requiresReservation,
            points: item.points.length > 0 ? item.points : [""],
            notes: item.notes || "",
            image: item.image || "",
            isActive: item.isActive,
        });
        setImagePreview(toPreviewUrl(item.image || ""));
        setIsEditOpen(true);
    };

    const handleImageChange = async (
        e: React.ChangeEvent<HTMLInputElement>,
    ) => {
        const file = e.target.files?.[0];
        if (!file) return;

        // ローカルプレビューを即度表示
        const reader = new FileReader();
        reader.onload = (ev) => setImagePreview(ev.target?.result as string);
        reader.readAsDataURL(file);

        // サーバーにアップロード
        setIsUploading(true);
        try {
            const body = new FormData();
            body.append("image", file);
            const res = await axios.post<{ url: string }>(
                "/admin/master/experiences/upload-image",
                body,
            );
            setFormData((f) => ({ ...f, image: res.data.url }));
        } catch {
            alert("画像のアップロードに失敗しました。もう一度お試しください。");
            setImagePreview("");
        } finally {
            setIsUploading(false);
        }
    };

    const handlePointChange = (index: number, value: string) => {
        setFormData((f) => {
            const pts = [...f.points];
            pts[index] = value;
            return { ...f, points: pts };
        });
    };

    const addPoint = () =>
        setFormData((f) => ({ ...f, points: [...f.points, ""] }));

    const removePoint = (index: number) =>
        setFormData((f) => ({
            ...f,
            points: f.points.filter((_, i) => i !== index),
        }));

    const handleSave = () => {
        if (!formData.name.trim()) return;
        if (
            formData.seasonTag !== "通年" &&
            (!isValidMD(formData.periodStart) || !isValidMD(formData.periodEnd))
        ) {
            alert(
                "通年以外の場合は有効期間（開始日・終了日）を入力してください。",
            );
            return;
        }
        const payload = {
            ...formData,
            points: formData.points.filter((p) => p.trim()),
        };
        if (editingItem) {
            router.patch(
                `/admin/master/experiences/${editingItem.dbId}`,
                payload,
                { onSuccess: () => setIsEditOpen(false) },
            );
        } else {
            router.post("/admin/master/experiences", payload, {
                onSuccess: () => setIsEditOpen(false),
            });
        }
    };

    const handleDelete = (dbId: number) => {
        if (confirm("この体験オプションを削除しますか？")) {
            router.delete(`/admin/master/experiences/${dbId}`);
        }
    };

    const sorted = [...experiences].sort((a, b) => b.popularity - a.popularity);
    const pagination = useAdminPagination(sorted);

    return (
        <AdminLayout
            currentPage="master-experiences"
            title="体験オプション管理"
        >
            <div className="max-w-7xl mx-auto">
                <div className="bg-white rounded-xl border border-gray-200">
                    <div className="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="w-10 h-10 bg-amber-100 rounded-lg flex items-center justify-center">
                                <FaStar className="w-4 h-4 text-amber-600" />
                            </div>
                            <div>
                                <h2 className="text-base text-gray-900">
                                    体験オプション一覧
                                </h2>
                                <p className="text-xs text-gray-500">
                                    人気順に表示 | 全{experiences.length}件
                                </p>
                            </div>
                        </div>
                        <button
                            onClick={openNew}
                            className="flex items-center gap-2 px-4 py-2 bg-[#0a2105] text-white rounded-lg text-sm hover:bg-[#071a04]"
                        >
                            <FaPlus className="w-3 h-3" /> 新規登録
                        </button>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full">
                            <thead>
                                <tr className="border-b border-gray-100 bg-gray-50">
                                    <th className="text-center px-4 py-3 text-xs text-gray-500 w-12">
                                        順位
                                    </th>
                                    <th className="text-left px-4 py-3 text-xs text-gray-500">
                                        プログラム名
                                    </th>
                                    <th className="text-left px-4 py-3 text-xs text-gray-500">
                                        料金
                                    </th>
                                    <th className="text-left px-4 py-3 text-xs text-gray-500">
                                        時期
                                    </th>
                                    <th className="text-center px-4 py-3 text-xs text-gray-500">
                                        予約
                                    </th>
                                    <th className="text-center px-4 py-3 text-xs text-gray-500">
                                        人気度
                                    </th>
                                    <th className="text-center px-4 py-3 text-xs text-gray-500">
                                        ステータス
                                    </th>
                                    <th className="text-right px-4 py-3 text-xs text-gray-500">
                                        操作
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {pagination.pageItems.map((e, pageIndex) => {
                                    const i =
                                        (pagination.currentPage - 1) *
                                            ADMIN_PAGE_SIZE +
                                        pageIndex;
                                    return (
                                        <tr
                                            key={e.id}
                                            className={`border-b border-gray-50 hover:bg-gray-50 ${!e.isActive ? "opacity-50" : ""}`}
                                        >
                                            <td className="px-4 py-3 text-center">
                                                <span
                                                    className={`w-6 h-6 inline-flex items-center justify-center rounded-full text-xs ${i === 0 ? "bg-yellow-400 text-yellow-900" : i === 1 ? "bg-gray-300 text-gray-700" : i === 2 ? "bg-orange-300 text-orange-900" : "bg-gray-100 text-gray-600"}`}
                                                >
                                                    {i + 1}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-2">
                                                    {e.image && (
                                                        <img
                                                            src={e.image}
                                                            alt=""
                                                            className="w-8 h-8 rounded object-cover flex-shrink-0"
                                                        />
                                                    )}
                                                    <div>
                                                        <div className="flex items-center gap-1.5">
                                                            <span className="text-sm text-gray-900">
                                                                {e.name}
                                                            </span>
                                                            {e.requiresReservation && (
                                                                <span className="px-1.5 py-0.5 bg-[#1b2f0e] text-[#d4b070] text-[10px] rounded">
                                                                    要予約
                                                                </span>
                                                            )}
                                                            {e.seasonTag && (
                                                                <span className="px-1.5 py-0.5 bg-amber-100 text-amber-800 text-[10px] rounded">
                                                                    {e.seasonTag}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <div className="text-xs text-gray-500 mt-0.5 max-w-xs truncate">
                                                            {e.description}
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-sm text-gray-600">
                                                {e.priceNote}
                                            </td>
                                            <td className="px-4 py-3 text-sm text-gray-600">
                                                {e.period}
                                            </td>
                                            <td className="px-4 py-3 text-center">
                                                <span
                                                    className={`px-2 py-0.5 rounded text-xs ${e.requiresReservation ? "bg-blue-100 text-blue-800" : "bg-gray-100 text-gray-500"}`}
                                                >
                                                    {e.requiresReservation
                                                        ? "要予約"
                                                        : "不要"}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-center">
                                                <div className="flex items-center gap-2 justify-center">
                                                    <div className="w-16 bg-gray-200 rounded-full h-1.5">
                                                        <div
                                                            className="bg-amber-500 h-1.5 rounded-full"
                                                            style={{
                                                                width: `${e.popularity}%`,
                                                            }}
                                                        />
                                                    </div>
                                                    <span className="text-xs text-gray-600">
                                                        {e.popularity}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-center">
                                                <span
                                                    className={`px-2 py-0.5 rounded text-xs ${e.isActive ? "bg-green-100 text-green-800" : "bg-gray-100 text-gray-600"}`}
                                                >
                                                    {e.isActive ? "有効" : "無効"}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <button
                                                        onClick={() =>
                                                            openEdit(e)
                                                        }
                                                        className="p-1.5 text-gray-500 hover:text-[#0a2105] hover:bg-[#e8f5e9] rounded"
                                                    >
                                                        <FaEdit className="w-3.5 h-3.5" />
                                                    </button>
                                                    <button
                                                        onClick={() =>
                                                            handleDelete(e.dbId)
                                                        }
                                                        className="p-1.5 text-gray-500 hover:text-red-600 hover:bg-red-50 rounded"
                                                    >
                                                        <FaTrashAlt className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    <AdminPagination
                        currentPage={pagination.currentPage}
                        totalItems={sorted.length}
                        onPageChange={pagination.setCurrentPage}
                    />
                </div>

                {/* 新規登録 / 編集モーダル */}
                {isEditOpen && (
                    <div
                        className="fixed inset-0 bg-black/50 flex items-start justify-center z-50 p-4 overflow-y-auto"
                        onClick={() => setIsEditOpen(false)}
                    >
                        <div
                            className="bg-white rounded-xl w-full max-w-2xl my-8"
                            onClick={(e) => e.stopPropagation()}
                        >
                            <div className="px-6 py-4 border-b border-gray-200 flex items-center justify-between sticky top-0 bg-white rounded-t-xl z-10">
                                <h3 className="text-base text-gray-900">
                                    {editingItem
                                        ? "体験オプション編集"
                                        : "体験オプション新規登録"}
                                </h3>
                                <button
                                    onClick={() => setIsEditOpen(false)}
                                    className="text-gray-400 hover:text-gray-600"
                                >
                                    <FaTimes className="w-4 h-4" />
                                </button>
                            </div>

                            <div className="px-6 py-5 space-y-6">
                                {/* 基本情報 */}
                                <section>
                                    <h4 className="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">
                                        基本情報
                                    </h4>
                                    <div className="space-y-3">
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                プログラム名{" "}
                                                <span className="text-red-500">
                                                    *
                                                </span>
                                            </label>
                                            <input
                                                type="text"
                                                value={formData.name}
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        name: e.target.value,
                                                    }))
                                                }
                                                placeholder="例: 田植え体験"
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                        <div className="grid grid-cols-2 gap-3">
                                            <div>
                                                <label className="text-xs text-gray-600 mb-1 block">
                                                    季節タグ
                                                </label>
                                                <select
                                                    value={formData.seasonTag}
                                                    onChange={(e) =>
                                                        setFormData((f) => ({
                                                            ...f,
                                                            seasonTag:
                                                                e.target.value,
                                                        }))
                                                    }
                                                    className="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                >
                                                    {SEASON_TAGS.map((s) => (
                                                        <option
                                                            key={s}
                                                            value={s}
                                                        >
                                                            {s}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div>
                                                <label className="text-xs text-gray-600 mb-1 block">
                                                    ステータス
                                                </label>
                                                <select
                                                    value={
                                                        formData.isActive
                                                            ? "true"
                                                            : "false"
                                                    }
                                                    onChange={(e) =>
                                                        setFormData((f) => ({
                                                            ...f,
                                                            isActive:
                                                                e.target
                                                                    .value ===
                                                                "true",
                                                        }))
                                                    }
                                                    className="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                >
                                                    <option value="true">
                                                        有効
                                                    </option>
                                                    <option value="false">
                                                        無効
                                                    </option>
                                                </select>
                                            </div>
                                        </div>
                                        {formData.seasonTag !== "通年" && (
                                            <div>
                                                <label className="text-xs text-gray-600 mb-1 block">
                                                    有効期間{" "}
                                                    <span className="text-red-500">
                                                        *
                                                    </span>
                                                    <span className="ml-1 text-gray-400 font-normal">
                                                        (毎年適用)
                                                    </span>
                                                </label>
                                                <div className="grid grid-cols-2 gap-3">
                                                    <div>
                                                        <label className="text-xs text-gray-400 mb-1 block">
                                                            開始
                                                        </label>
                                                        <div className="flex gap-1.5 items-center">
                                                            <select
                                                                value={
                                                                    parseMD(
                                                                        formData.periodStart,
                                                                    ).m
                                                                }
                                                                onChange={(e) =>
                                                                    setFormData(
                                                                        (
                                                                            f,
                                                                        ) => ({
                                                                            ...f,
                                                                            periodStart:
                                                                                formatMD(
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                                    parseMD(
                                                                                        f.periodStart,
                                                                                    )
                                                                                        .d,
                                                                                ),
                                                                        }),
                                                                    )
                                                                }
                                                                className="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                            >
                                                                <option value="">
                                                                    月
                                                                </option>
                                                                {MONTHS.map(
                                                                    (m) => (
                                                                        <option
                                                                            key={
                                                                                m
                                                                            }
                                                                            value={
                                                                                m
                                                                            }
                                                                        >
                                                                            {parseInt(
                                                                                m,
                                                                            )}
                                                                            月
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                            <span className="text-gray-400 text-sm">
                                                                /
                                                            </span>
                                                            <select
                                                                value={
                                                                    parseMD(
                                                                        formData.periodStart,
                                                                    ).d
                                                                }
                                                                onChange={(e) =>
                                                                    setFormData(
                                                                        (
                                                                            f,
                                                                        ) => ({
                                                                            ...f,
                                                                            periodStart:
                                                                                formatMD(
                                                                                    parseMD(
                                                                                        f.periodStart,
                                                                                    )
                                                                                        .m,
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                                ),
                                                                        }),
                                                                    )
                                                                }
                                                                className="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                            >
                                                                <option value="">
                                                                    日
                                                                </option>
                                                                {DAYS.map(
                                                                    (d) => (
                                                                        <option
                                                                            key={
                                                                                d
                                                                            }
                                                                            value={
                                                                                d
                                                                            }
                                                                        >
                                                                            {parseInt(
                                                                                d,
                                                                            )}
                                                                            日
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <label className="text-xs text-gray-400 mb-1 block">
                                                            終了
                                                        </label>
                                                        <div className="flex gap-1.5 items-center">
                                                            <select
                                                                value={
                                                                    parseMD(
                                                                        formData.periodEnd,
                                                                    ).m
                                                                }
                                                                onChange={(e) =>
                                                                    setFormData(
                                                                        (
                                                                            f,
                                                                        ) => ({
                                                                            ...f,
                                                                            periodEnd:
                                                                                formatMD(
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                                    parseMD(
                                                                                        f.periodEnd,
                                                                                    )
                                                                                        .d,
                                                                                ),
                                                                        }),
                                                                    )
                                                                }
                                                                className="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                            >
                                                                <option value="">
                                                                    月
                                                                </option>
                                                                {MONTHS.map(
                                                                    (m) => (
                                                                        <option
                                                                            key={
                                                                                m
                                                                            }
                                                                            value={
                                                                                m
                                                                            }
                                                                        >
                                                                            {parseInt(
                                                                                m,
                                                                            )}
                                                                            月
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                            <span className="text-gray-400 text-sm">
                                                                /
                                                            </span>
                                                            <select
                                                                value={
                                                                    parseMD(
                                                                        formData.periodEnd,
                                                                    ).d
                                                                }
                                                                onChange={(e) =>
                                                                    setFormData(
                                                                        (
                                                                            f,
                                                                        ) => ({
                                                                            ...f,
                                                                            periodEnd:
                                                                                formatMD(
                                                                                    parseMD(
                                                                                        f.periodEnd,
                                                                                    )
                                                                                        .m,
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                                ),
                                                                        }),
                                                                    )
                                                                }
                                                                className="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                            >
                                                                <option value="">
                                                                    日
                                                                </option>
                                                                {DAYS.map(
                                                                    (d) => (
                                                                        <option
                                                                            key={
                                                                                d
                                                                            }
                                                                            value={
                                                                                d
                                                                            }
                                                                        >
                                                                            {parseInt(
                                                                                d,
                                                                            )}
                                                                            日
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        )}
                                        <div className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                id="requiresReservation"
                                                checked={
                                                    formData.requiresReservation
                                                }
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        requiresReservation:
                                                            e.target.checked,
                                                    }))
                                                }
                                                className="w-4 h-4 accent-[#0a2105] cursor-pointer"
                                            />
                                            <label
                                                htmlFor="requiresReservation"
                                                className="text-sm text-gray-700 cursor-pointer select-none"
                                            >
                                                要予約（フロントに「要予約」バッジを表示）
                                            </label>
                                        </div>
                                    </div>
                                </section>

                                {/* メイン画像 */}
                                <section>
                                    <h4 className="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">
                                        メイン画像
                                    </h4>
                                    <div
                                        className="border-2 border-dashed border-gray-300 rounded-lg overflow-hidden cursor-pointer hover:border-[#0a2105] transition-colors"
                                        onClick={() =>
                                            fileInputRef.current?.click()
                                        }
                                    >
                                        {imagePreview ? (
                                            <div className="relative group">
                                                <img
                                                    src={imagePreview}
                                                    alt="プレビュー"
                                                    className="w-full h-48 object-cover"
                                                />
                                                <div className="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                                    <span className="text-white text-sm">
                                                        クリックして変更
                                                    </span>
                                                </div>
                                            </div>
                                        ) : (
                                            <div className="h-32 flex flex-col items-center justify-center gap-2 text-gray-400">
                                                <FaImage className="w-8 h-8" />
                                                <span className="text-sm">
                                                    クリックして画像を選択
                                                </span>
                                                <span className="text-xs">
                                                    JPG / PNG / WebP 推奨
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                    <input
                                        ref={fileInputRef}
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={handleImageChange}
                                    />
                                    {imagePreview && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setImagePreview("");
                                                setFormData((f) => ({
                                                    ...f,
                                                    image: "",
                                                }));
                                            }}
                                            className="mt-1.5 text-xs text-red-500 hover:text-red-700"
                                        >
                                            画像を削除
                                        </button>
                                    )}
                                </section>

                                {/* 料金・詳細情報 */}
                                <section>
                                    <h4 className="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">
                                        料金・詳細情報
                                    </h4>
                                    <div className="mb-3">
                                        <label className="text-xs text-gray-600 mb-1 block">
                                            料金計算単位
                                        </label>
                                        <div className="flex gap-4">
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input
                                                    type="radio"
                                                    name="pricingType"
                                                    value="per_person"
                                                    checked={
                                                        formData.pricingType ===
                                                        "per_person"
                                                    }
                                                    onChange={() =>
                                                        setFormData((f) => ({
                                                            ...f,
                                                            pricingType:
                                                                "per_person",
                                                        }))
                                                    }
                                                    className="accent-[#0a2105]"
                                                />
                                                <span className="text-sm text-gray-700">
                                                    人数計算（1人あたり）
                                                </span>
                                            </label>
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input
                                                    type="radio"
                                                    name="pricingType"
                                                    value="per_group"
                                                    checked={
                                                        formData.pricingType ===
                                                        "per_group"
                                                    }
                                                    onChange={() =>
                                                        setFormData((f) => ({
                                                            ...f,
                                                            pricingType:
                                                                "per_group",
                                                        }))
                                                    }
                                                    className="accent-[#0a2105]"
                                                />
                                                <span className="text-sm text-gray-700">
                                                    組計算（人数に関係なく一律）
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                料金（円）
                                            </label>
                                            <input
                                                type="text"
                                                inputMode="numeric"
                                                pattern="[0-9]*"
                                                value={formData.price}
                                                onChange={(e) => {
                                                    const sanitized = e.target.value.replace(/[^0-9]/g, "");
                                                    setFormData((f) => ({
                                                        ...f,
                                                        price: sanitized === "" ? 0 : parseInt(sanitized),
                                                    }))
                                                }}
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                料金表示テキスト
                                            </label>
                                            <input
                                                type="text"
                                                value={formData.priceNote}
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        priceNote:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="例: ¥4,500/人"
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                所要時間
                                            </label>
                                            <input
                                                type="text"
                                                value={formData.duration}
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        duration:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="例: 約2〜3時間"
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                推奨人数
                                            </label>
                                            <input
                                                type="text"
                                                value={
                                                    formData.recommendedPeople
                                                }
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        recommendedPeople:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="例: 2〜6名"
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                時期
                                            </label>
                                            <input
                                                type="text"
                                                value={formData.period}
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        period: e.target.value,
                                                    }))
                                                }
                                                placeholder="例: 5〜6月"
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label className="text-xs text-gray-600 mb-1 block">
                                                シーズン（内部管理用）
                                            </label>
                                            <input
                                                type="text"
                                                value={formData.season}
                                                onChange={(e) =>
                                                    setFormData((f) => ({
                                                        ...f,
                                                        season: e.target.value,
                                                    }))
                                                }
                                                placeholder="例: 4月〜11月"
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                            />
                                        </div>
                                    </div>
                                </section>

                                {/* 説明文 */}
                                <section>
                                    <h4 className="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">
                                        説明文
                                    </h4>
                                    <textarea
                                        value={formData.description}
                                        onChange={(e) =>
                                            setFormData((f) => ({
                                                ...f,
                                                description: e.target.value,
                                            }))
                                        }
                                        placeholder="体験の概要・魅力を記入してください"
                                        className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm resize-none focus:ring-2 focus:ring-[#0a2105] outline-none"
                                        rows={4}
                                    />
                                </section>

                                {/* ポイント・特徴 */}
                                <section>
                                    <div className="flex items-center justify-between mb-3">
                                        <h4 className="text-xs font-semibold text-gray-400 uppercase tracking-wider">
                                            ポイント・特徴（チェックマーク付き）
                                        </h4>
                                        <button
                                            type="button"
                                            onClick={addPoint}
                                            className="flex items-center gap-1 text-xs text-[#0a2105] hover:underline"
                                        >
                                            <FaPlus className="w-2.5 h-2.5" />{" "}
                                            追加
                                        </button>
                                    </div>
                                    <div className="space-y-2">
                                        {formData.points.map((pt, idx) => (
                                            <div
                                                key={idx}
                                                className="flex items-center gap-2"
                                            >
                                                <FaGripLines className="w-3 h-3 text-gray-300 flex-shrink-0" />
                                                <input
                                                    type="text"
                                                    value={pt}
                                                    onChange={(e) =>
                                                        handlePointChange(
                                                            idx,
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder={`ポイント ${idx + 1}`}
                                                    className="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#0a2105] outline-none"
                                                />
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        removePoint(idx)
                                                    }
                                                    disabled={
                                                        formData.points
                                                            .length <= 1
                                                    }
                                                    className="p-1.5 text-gray-400 hover:text-red-500 disabled:opacity-30 disabled:cursor-not-allowed"
                                                >
                                                    <FaTimes className="w-3 h-3" />
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                </section>

                                {/* 注意事項 */}
                                <section>
                                    <h4 className="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">
                                        注意事項（※テキスト）
                                    </h4>
                                    <textarea
                                        value={formData.notes}
                                        onChange={(e) =>
                                            setFormData((f) => ({
                                                ...f,
                                                notes: e.target.value,
                                            }))
                                        }
                                        placeholder="例: 前日までのご予約が必要です。当日の天候により内容を変更する場合があります。"
                                        className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm resize-none focus:ring-2 focus:ring-[#0a2105] outline-none"
                                        rows={2}
                                    />
                                </section>

                                {/* アクション */}
                                <div className="flex gap-3 pt-2 pb-1">
                                    <button
                                        onClick={() => setIsEditOpen(false)}
                                        className="flex-1 py-2.5 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50"
                                    >
                                        キャンセル
                                    </button>
                                    <button
                                        onClick={handleSave}
                                        disabled={
                                            !formData.name.trim() || isUploading
                                        }
                                        className="flex-1 py-2.5 bg-[#0a2105] text-white rounded-lg text-sm hover:bg-[#071a04] disabled:opacity-40 disabled:cursor-not-allowed"
                                    >
                                        {isUploading
                                            ? "画像アップロード中…"
                                            : editingItem
                                              ? "更新する"
                                              : "登録する"}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
