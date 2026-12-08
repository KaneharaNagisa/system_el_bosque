import { AlertCircle, AlertTriangle, Info, ExternalLink } from "lucide-react";

interface MaintenancePageProps {
    isActive: boolean;
    maintenanceType: string;
    startTime?: string;
    endTime?: string;
    reason?: string;
    message: string;
    scope: string;
    lineOfficialAccount?: string;
    alertLevel: string;
}

const alertLevelConfig = {
    info: {
        bgColor: "bg-blue-100",
        textColor: "text-blue-800",
        iconColor: "text-blue-600",
        icon: Info,
        accentColor: "bg-blue-500",
    },
    warning: {
        bgColor: "bg-yellow-100",
        textColor: "text-yellow-800",
        iconColor: "text-yellow-600",
        icon: AlertTriangle,
        accentColor: "bg-yellow-500",
    },
    error: {
        bgColor: "bg-red-100",
        textColor: "text-red-800",
        iconColor: "text-red-600",
        icon: AlertCircle,
        accentColor: "bg-red-500",
    },
};

export default function MaintenancePage(props: MaintenancePageProps) {
    if (!props.isActive || !props.message) {
        return null;
    }

    const config = alertLevelConfig[props.alertLevel as keyof typeof alertLevelConfig] || alertLevelConfig.warning;
    const Icon = config.icon;

    return (
        <div className={`min-h-screen ${config.bgColor} flex items-center justify-center p-4`}>
            <div className="w-full max-w-2xl">
                {/* ヘッダーバー */}
                <div className={`${config.accentColor} h-1 w-full mb-8`}></div>

                {/* メインコンテンツ */}
                <div className="bg-white rounded-xl shadow-lg p-8 md:p-12">
                    {/* アイコン */}
                    <div className="flex justify-center mb-6">
                        <div className={`w-16 h-16 rounded-full ${config.bgColor} flex items-center justify-center`}>
                            <Icon className={`w-8 h-8 ${config.iconColor}`} />
                        </div>
                    </div>

                    {/* タイトル */}
                    <h1 className={`text-3xl md:text-4xl font-bold ${config.textColor} text-center mb-4`}>
                        メンテナンス中
                    </h1>

                    {/* 説明文 */}
                    <div className={`${config.textColor} space-y-4 mb-8`}>
                        {props.reason && (
                            <p className="text-center text-lg">
                                <span className="font-semibold">理由:</span> {props.reason}
                            </p>
                        )}

                        {props.maintenanceType === "scheduled" && props.startTime && props.endTime && (
                            <p className="text-center text-lg">
                                <span className="font-semibold">予定期間:</span> {props.startTime} ～ {props.endTime}
                            </p>
                        )}

                        {props.maintenanceType === "ongoing" && (
                            <p className="text-center text-lg">
                                <span className="font-semibold">ステータス:</span> 常時メンテナンス中
                            </p>
                        )}
                    </div>

                    {/* メインメッセージ */}
                    <div className={`${config.textColor} bg-opacity-10 ${config.bgColor} rounded-lg p-6 mb-8`}>
                        <p className="text-center whitespace-pre-wrap text-lg leading-relaxed">
                            {props.message}
                        </p>
                    </div>

                    {/* LINE連絡先 */}
                    {props.lineOfficialAccount && (
                        <div className="flex justify-center">
                            <a
                                href={props.lineOfficialAccount}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={`inline-flex items-center gap-2 px-6 py-3 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-colors font-medium text-base`}
                            >
                                <svg className="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M19.365 9.863c.349-1.754-1.145-3.422-3.44-3.422-2.288 0-4.09 1.668-4.4 3.422-.349 1.763 1.145 3.431 3.44 3.431 2.288 0 4.09-1.668 4.4-3.431M6.577 2.5c-2.287 0-4.09 1.669-4.4 3.432-.349 1.754 1.145 3.421 3.44 3.421 2.288 0 4.09-1.667 4.4-3.421.349-1.763-1.145-3.432-3.44-3.432M2 12c0 1.763 1.145 3.431 3.44 3.431 2.288 0 4.09-1.668 4.4-3.431.349-1.754-1.145-3.422-3.44-3.422-2.288 0-4.09 1.668-4.4 3.422M12 20.5c0-2.296-1.668-4.09-3.431-4.4-1.754-.349-3.422 1.145-3.422 3.44 0 2.288 1.668 4.09 3.422 4.4 1.763.349 3.431-1.145 3.431-3.44" />
                                </svg>
                                LINE公式アカウントで最新情報を確認
                                <ExternalLink className="w-4 h-4" />
                            </a>
                        </div>
                    )}

                    {/* フッター情報 */}
                    <div className={`mt-8 pt-6 border-t border-gray-200 text-center ${config.textColor} text-sm opacity-75`}>
                        <p>ご不便をおかけして申し訳ございません。</p>
                        <p>メンテナンス完了までお待ちください。</p>
                    </div>
                </div>

                {/* 背景装飾 */}
                <div className={`mt-12 text-center ${config.textColor} opacity-20`}>
                    <div className="inline-block">
                        <Icon className="w-24 h-24" />
                    </div>
                </div>
            </div>
        </div>
    );
}
