import { useState } from "react";
import { router, usePage } from "@inertiajs/react";
import AdminLayout from "../../Components/Admin/Layout";
import type { SharedProps } from "../../types";
import {
    FaTools,
    FaToggleOn,
    FaToggleOff,
    FaClock,
    FaHeartbeat,
} from "react-icons/fa";

interface MaintenanceData {
    id?: number;
    isActive: boolean;
    maintenanceType: string;
    startTime: string;
    endTime: string;
    reason: string;
    message: string;
    scope: string;
    lineOfficialAccount: string;
    alertLevel: string;
    createdAt?: string;
    updatedAt?: string;
}

const scopeLabels: Record<string, string> = {
    all: "全体",
    accommodation: "宿泊のみ",
    dayuse: "時間貸しのみ",
};

const alertLevelLabels: Record<string, string> = {
    info: "情報",
    warning: "警告",
    error: "エラー",
};

const alertLevelColors: Record<string, string> = {
    info: "bg-blue-100 border-blue-300",
    warning: "bg-yellow-100 border-yellow-300",
    error: "bg-red-100 border-red-300",
};

export default function Maintenance({ data }: { data?: MaintenanceData }) {
    const { dayUseEnabled } = usePage<SharedProps>().props;

    // Provide comprehensive default values to prevent undefined states
    const defaultData = {
        isActive: data?.isActive ?? false,
        maintenanceType: data?.maintenanceType ?? 'ongoing',
        startTime: data?.startTime ?? '',
        endTime: data?.endTime ?? '',
        reason: data?.reason ?? '',
        message: data?.message ?? '',
        scope: data?.scope ?? 'all',
        lineOfficialAccount: data?.lineOfficialAccount ?? '',
        alertLevel: data?.alertLevel ?? 'info',
    };

    const [formData, setFormData] = useState({
        is_active: defaultData.isActive,
        maintenance_type: defaultData.maintenanceType,
        start_time: defaultData.startTime,
        end_time: defaultData.endTime,
        reason: defaultData.reason,
        message: defaultData.message,
        scope: defaultData.scope,
        line_official_account: defaultData.lineOfficialAccount,
        alert_level: defaultData.alertLevel,
    });

    const [isEditing, setIsEditing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const handleChange = (
        e: React.ChangeEvent<
            HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
        >
    ) => {
        const { name, value, type } = e.target;
        const checked = (e.target as HTMLInputElement).checked;
        setFormData((prev) => ({
            ...prev,
            [name]: type === "checkbox" ? checked : value,
        }));
    };

    const handleSave = () => {
        setErrors({});
        router.patch("/admin/maintenance", formData, {
            onSuccess: () => setIsEditing(false),
            onError: (errors) => setErrors(errors as Record<string, string>),
        });
    };

    return (
        <AdminLayout currentPage="maintenance" title="メンテナンス管理">
            <div className="max-w-4xl mx-auto">
                <div className="bg-white rounded-xl border border-gray-200">
                    <div className="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center">
                                <FaTools className="w-4 h-4 text-purple-600" />
                            </div>
                            <div>
                                <h2 className="text-base text-gray-900">
                                    メンテナンス管理
                                </h2>
                                <p className="text-xs text-gray-500">
                                    システムメンテナンス情報を管理します
                                </p>
                            </div>
                        </div>
                        <button
                            onClick={() => setIsEditing(!isEditing)}
                            className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm"
                        >
                            {isEditing ? "キャンセル" : "編集"}
                        </button>
                    </div>

                    <div className="p-6 space-y-6">
                        {/* メンテナンス有効/無効 */}
                        <div className="bg-gray-50 rounded-lg p-4 border border-gray-200">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h3 className="text-sm font-semibold text-gray-900">
                                        メンテナンスフラグ
                                    </h3>
                                    <p className="text-xs text-gray-500 mt-1">
                                        メンテナンス画面の表示を有効/無効にします
                                    </p>
                                </div>
                                {isEditing ? (
                                    <label className="flex items-center cursor-pointer">
                                        <input
                                            type="checkbox"
                                            name="is_active"
                                            checked={formData.is_active}
                                            onChange={handleChange}
                                            className="sr-only"
                                        />
                                        {formData.is_active ? (
                                            <FaToggleOn className="w-8 h-8 text-green-600" />
                                        ) : (
                                            <FaToggleOff className="w-8 h-8 text-gray-400" />
                                        )}
                                    </label>
                                ) : (
                                    <span
                                        className={`inline-flex items-center px-3 py-1 rounded-full text-xs font-medium ${
                                            defaultData.isActive
                                                ? "bg-green-100 text-green-800"
                                                : "bg-gray-100 text-gray-800"
                                        }`}
                                    >
                                        {defaultData.isActive
                                            ? "有効"
                                            : "無効"}
                                    </span>
                                )}
                            </div>
                        </div>

                        {/* メンテナンスタイプ */}
                        <div>
                            <label className="block text-sm font-semibold text-gray-900 mb-3">
                                メンテナンスタイプ
                            </label>
                            {isEditing ? (
                                <div className="grid grid-cols-2 gap-3">
                                    <label className="flex items-center p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                        style={{
                                            backgroundColor:
                                                formData.maintenance_type ===
                                                "scheduled"
                                                    ? "#f0f9ff"
                                                    : "transparent",
                                        }}
                                    >
                                        <input
                                            type="radio"
                                            name="maintenance_type"
                                            value="scheduled"
                                            checked={
                                                formData.maintenance_type ===
                                                "scheduled"
                                            }
                                            onChange={handleChange}
                                            className="mr-2"
                                        />
                                        <span className="text-sm font-medium text-gray-900">
                                            期間指定
                                        </span>
                                    </label>
                                    <label className="flex items-center p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                        style={{
                                            backgroundColor:
                                                formData.maintenance_type ===
                                                "ongoing"
                                                    ? "#f0f9ff"
                                                    : "transparent",
                                        }}
                                    >
                                        <input
                                            type="radio"
                                            name="maintenance_type"
                                            value="ongoing"
                                            checked={
                                                formData.maintenance_type ===
                                                "ongoing"
                                            }
                                            onChange={handleChange}
                                            className="mr-2"
                                        />
                                        <span className="text-sm font-medium text-gray-900">
                                            常時メンテナンス中
                                        </span>
                                    </label>
                                </div>
                            ) : (
                                <div className="inline-flex items-center px-3 py-2 bg-blue-50 text-blue-700 rounded-lg text-sm font-medium border border-blue-200">
                                    <FaClock className="w-4 h-4 mr-2" />
                                    {formData.maintenance_type ===
                                    "scheduled"
                                        ? "期間指定"
                                        : "常時メンテナンス中"}
                                </div>
                            )}
                        </div>

                        {/* 期間指定の場合のみ表示 */}
                        {(formData.maintenance_type === "scheduled" ||
                            !isEditing) && (
                            <div className="grid grid-cols-2 gap-6">
                                <div>
                                    <label className="block text-sm font-semibold text-gray-900 mb-2">
                                        メンテナンス開始日時
                                        {formData.maintenance_type ===
                                            "scheduled" && (
                                            <span className="text-red-600">
                                                *
                                            </span>
                                        )}
                                    </label>
                                    {isEditing ? (
                                        <>
                                            <input
                                                type="datetime-local"
                                                name="start_time"
                                                value={formData.start_time}
                                                onChange={handleChange}
                                                disabled={
                                                    formData.maintenance_type !==
                                                    "scheduled"
                                                }
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg disabled:bg-gray-100"
                                            />
                                            {errors.start_time && (
                                                <p className="mt-1 text-xs text-red-600">
                                                    {errors.start_time}
                                                </p>
                                            )}
                                        </>
                                    ) : (
                                        <p className="text-sm text-gray-900">
                                            {data.startTime
                                                ? new Date(
                                                      data.startTime
                                                  ).toLocaleString("ja-JP")
                                                : "-"}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label className="block text-sm font-semibold text-gray-900 mb-2">
                                        メンテナンス終了日時
                                        {formData.maintenance_type ===
                                            "scheduled" && (
                                            <span className="text-red-600">
                                                *
                                            </span>
                                        )}
                                    </label>
                                    {isEditing ? (
                                        <>
                                            <input
                                                type="datetime-local"
                                                name="end_time"
                                                value={formData.end_time}
                                                onChange={handleChange}
                                                disabled={
                                                    formData.maintenance_type !==
                                                    "scheduled"
                                                }
                                                className="w-full px-3 py-2 border border-gray-300 rounded-lg disabled:bg-gray-100"
                                            />
                                            {errors.end_time && (
                                                <p className="mt-1 text-xs text-red-600">
                                                    {errors.end_time}
                                                </p>
                                            )}
                                        </>
                                    ) : (
                                        <p className="text-sm text-gray-900">
                                            {data.endTime
                                                ? new Date(
                                                      data.endTime
                                                  ).toLocaleString("ja-JP")
                                                : "-"}
                                        </p>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* メンテナンス理由 */}
                        <div>
                            <label className="block text-sm font-semibold text-gray-900 mb-2">
                                メンテナンス理由
                            </label>
                            {isEditing ? (
                                <>
                                    <input
                                        type="text"
                                        name="reason"
                                        value={formData.reason}
                                        onChange={handleChange}
                                        placeholder="例: サーバー保守、機能改善"
                                        maxLength={255}
                                        className="w-full px-3 py-2 border border-gray-300 rounded-lg"
                                    />
                                    {errors.reason && (
                                        <p className="mt-1 text-xs text-red-600">
                                            {errors.reason}
                                        </p>
                                    )}
                                </>
                            ) : (
                                <p className="text-sm text-gray-900">
                                    {defaultData.reason || "-"}
                                </p>
                            )}
                        </div>

                        {/* 表示文言 */}
                        <div>
                            <label className="block text-sm font-semibold text-gray-900 mb-2">
                                メンテナンス時の表示文言
                                <span className="text-red-600">*</span>
                            </label>
                            {isEditing ? (
                                <>
                                    <textarea
                                        name="message"
                                        value={formData.message}
                                        onChange={handleChange}
                                        placeholder="メンテナンス中に表示する文言を入力してください"
                                        maxLength={1000}
                                        rows={4}
                                        className="w-full px-3 py-2 border border-gray-300 rounded-lg"
                                    />
                                    <p className="mt-1 text-xs text-gray-500">
                                        {formData.message.length} / 1000
                                    </p>
                                    {errors.message && (
                                        <p className="mt-1 text-xs text-red-600">
                                            {errors.message}
                                        </p>
                                    )}
                                </>
                            ) : (
                                <p className="text-sm text-gray-900 whitespace-pre-wrap">
                                    {defaultData.message || "-"}
                                </p>
                            )}
                        </div>

                        {/* 影響範囲 */}
                        <div>
                            <label className="block text-sm font-semibold text-gray-900 mb-3">
                                影響範囲
                            </label>
                            {isEditing ? (
                                <div className="grid grid-cols-3 gap-3">
                                    {Object.entries(scopeLabels).map(
                                        ([value, label]) =>
                                            (value !== "dayuse" ||
                                                dayUseEnabled) && (
                                                <label
                                                    key={value}
                                                    className="flex items-center p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50"
                                                    style={{
                                                        backgroundColor:
                                                            formData.scope ===
                                                            value
                                                                ? "#f0f9ff"
                                                                : "transparent",
                                                    }}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="scope"
                                                        value={value}
                                                        checked={
                                                            formData.scope ===
                                                            value
                                                        }
                                                        onChange={handleChange}
                                                        className="mr-2"
                                                    />
                                                    <span className="text-sm font-medium text-gray-900">
                                                        {label}
                                                    </span>
                                                </label>
                                            )
                                    )}
                                </div>
                            ) : (
                                <div className="inline-flex items-center px-3 py-2 bg-green-50 text-green-700 rounded-lg text-sm font-medium border border-green-200">
                                    <FaHeartbeat className="w-4 h-4 mr-2" />
                                    {scopeLabels[defaultData.scope] || defaultData.scope}
                                </div>
                            )}
                        </div>

                        {/* 警告レベル */}
                        <div>
                            <label className="block text-sm font-semibold text-gray-900 mb-3">
                                警告レベル
                            </label>
                            {isEditing ? (
                                <div className="grid grid-cols-3 gap-3">
                                    {Object.entries(alertLevelLabels).map(
                                        ([value, label]) => (
                                            <label
                                                key={value}
                                                className={`flex items-center p-3 border rounded-lg cursor-pointer ${alertLevelColors[value]}`}
                                                style={{
                                                    opacity:
                                                        formData.alert_level ===
                                                        value
                                                            ? 1
                                                            : 0.6,
                                                }}
                                            >
                                                <input
                                                    type="radio"
                                                    name="alert_level"
                                                    value={value}
                                                    checked={
                                                        formData.alert_level ===
                                                        value
                                                    }
                                                    onChange={handleChange}
                                                    className="mr-2"
                                                />
                                                <span className="text-sm font-medium">
                                                    {label}
                                                </span>
                                            </label>
                                        )
                                    )}
                                </div>
                            ) : (
                                <div
                                    className={`inline-flex items-center px-3 py-2 rounded-lg text-sm font-medium border ${
                                        alertLevelColors[defaultData.alertLevel]
                                    }`}
                                >
                                    {alertLevelLabels[defaultData.alertLevel] ||
                                        defaultData.alertLevel}
                                </div>
                            )}
                        </div>

                        {/* LINE公式アカウント */}
                        <div>
                            <label className="block text-sm font-semibold text-gray-900 mb-2">
                                LINE公式アカウント連絡先
                            </label>
                            {isEditing ? (
                                <>
                                    <input
                                        type="url"
                                        name="line_official_account"
                                        value={formData.line_official_account}
                                        onChange={handleChange}
                                        placeholder="例: https://line.me/R/ti/p/..."
                                        className="w-full px-3 py-2 border border-gray-300 rounded-lg"
                                    />
                                    <p className="mt-1 text-xs text-gray-500">
                                        メンテナンス画面にLINE公式アカウントへのリンクを表示します
                                    </p>
                                    {errors.line_official_account && (
                                        <p className="mt-1 text-xs text-red-600">
                                            {errors.line_official_account}
                                        </p>
                                    )}
                                </>
                            ) : (
                                <>
                                    {defaultData.lineOfficialAccount ? (
                                        <a
                                            href={defaultData.lineOfficialAccount}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="text-sm text-blue-600 hover:underline break-all"
                                        >
                                            {defaultData.lineOfficialAccount}
                                        </a>
                                    ) : (
                                        <p className="text-sm text-gray-500">
                                            -
                                        </p>
                                    )}
                                </>
                            )}
                        </div>

                        {/* 更新情報 */}
                        {!isEditing && data?.updatedAt && (
                            <div className="mt-6 p-4 bg-gray-50 rounded-lg border border-gray-200">
                                <p className="text-xs text-gray-600">
                                    最終更新: {data.updatedAt}
                                </p>
                            </div>
                        )}

                        {/* 保存ボタン */}
                        {isEditing && (
                            <div className="flex justify-end gap-2 pt-6 border-t border-gray-200">
                                <button
                                    onClick={() => setIsEditing(false)}
                                    className="px-4 py-2 bg-gray-200 text-gray-900 rounded-lg hover:bg-gray-300 text-sm"
                                >
                                    キャンセル
                                </button>
                                <button
                                    onClick={handleSave}
                                    className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm"
                                >
                                    保存
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
