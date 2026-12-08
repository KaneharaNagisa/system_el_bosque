import { AlertCircle, AlertTriangle, Info, ExternalLink } from "lucide-react";

interface MaintenanceProps {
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
        bgColor: "bg-blue-50",
        borderColor: "border-blue-200",
        textColor: "text-blue-800",
        iconColor: "text-blue-600",
        icon: Info,
    },
    warning: {
        bgColor: "bg-yellow-50",
        borderColor: "border-yellow-200",
        textColor: "text-yellow-800",
        iconColor: "text-yellow-600",
        icon: AlertTriangle,
    },
    error: {
        bgColor: "bg-red-50",
        borderColor: "border-red-200",
        textColor: "text-red-800",
        iconColor: "text-red-600",
        icon: AlertCircle,
    },
};

export default function MaintenanceAlert(props: MaintenanceProps) {
    if (!props.isActive || !props.message) {
        return null;
    }

    const config = alertLevelConfig[props.alertLevel as keyof typeof alertLevelConfig] || alertLevelConfig.warning;
    const Icon = config.icon;

    return (
        <div className={`${config.bgColor} border-2 ${config.borderColor} rounded-lg p-6 my-6`}>
            <div className="flex gap-4">
                <div className="flex-shrink-0">
                    <Icon className={`w-6 h-6 ${config.iconColor}`} />
                </div>
                <div className="flex-grow">
                    <h3 className={`text-lg font-semibold ${config.textColor} mb-2`}>
                        メンテナンス中
                    </h3>
                    <div className={`${config.textColor} space-y-2`}>
                        {props.reason && (
                            <p className="text-sm">
                                <span className="font-semibold">理由:</span> {props.reason}
                            </p>
                        )}

                        {props.maintenanceType === "scheduled" && props.startTime && props.endTime && (
                            <p className="text-sm">
                                <span className="font-semibold">予定期間:</span> {props.startTime} ～ {props.endTime}
                            </p>
                        )}

                        {props.maintenanceType === "ongoing" && (
                            <p className="text-sm">
                                <span className="font-semibold">ステータス:</span> 常時メンテナンス中
                            </p>
                        )}

                        <div className="mt-3 pt-3 border-t border-current border-opacity-20">
                            <p className="text-sm whitespace-pre-wrap">{props.message}</p>
                        </div>

                        {props.lineOfficialAccount && (
                            <div className="mt-4 pt-4 border-t border-current border-opacity-20">
                                <a
                                    href={props.lineOfficialAccount}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={`inline-flex items-center gap-2 px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-colors text-sm font-medium`}
                                >
                                    <svg className="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M19.365 9.863c.349-1.754-1.145-3.422-3.44-3.422-2.288 0-4.09 1.668-4.4 3.422-.349 1.763 1.145 3.431 3.44 3.431 2.288 0 4.09-1.668 4.4-3.431M6.577 2.5c-2.287 0-4.09 1.669-4.4 3.432-.349 1.754 1.145 3.421 3.44 3.421 2.288 0 4.09-1.667 4.4-3.421.349-1.763-1.145-3.432-3.44-3.432M2 12c0 1.763 1.145 3.431 3.44 3.431 2.288 0 4.09-1.668 4.4-3.431.349-1.754-1.145-3.422-3.44-3.422-2.288 0-4.09 1.668-4.4 3.422M12 20.5c0-2.296-1.668-4.09-3.431-4.4-1.754-.349-3.422 1.145-3.422 3.44 0 2.288 1.668 4.09 3.422 4.4 1.763.349 3.431-1.145 3.431-3.44" />
                                    </svg>
                                    LINE公式アカウントで最新情報を確認
                                    <ExternalLink className="w-4 h-4" />
                                </a>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
