import { Head, usePage } from "@inertiajs/react";
import MaintenanceAlert from "../../Components/MaintenanceAlert";
import MaintenancePage from "../../Components/MaintenancePage";
import { Layout } from "../../Public/components/Layout";
import { AuthProvider } from "../../Public/context/AuthContext";
import { About } from "../../Public/pages/About";
import { Area } from "../../Public/pages/Area";
import { Contact } from "../../Public/pages/Contact";
import { DayUse } from "../../Public/pages/DayUse";
import {
    DayUseLogin,
    DayUseMyPage,
    DayUseRegister,
    DayUseReservation,
} from "../../Public/pages/DayUseMembers";
import { Experiences } from "../../Public/pages/Experiences";
import { FAQ } from "../../Public/pages/FAQ";
import { Home } from "../../Public/pages/Home";
import { Login } from "../../Public/pages/Login";
import { MyPage } from "../../Public/pages/MyPage";
import { NewsList } from "../../Public/pages/NewsList";
import { PasswordReset } from "../../Public/pages/PasswordReset";
import { FixedPage } from "../../Public/pages/FixedPage";
import { Pricing } from "../../Public/pages/Pricing";
import { Register } from "../../Public/pages/Register";
import { Reservation } from "../../Public/pages/Reservation";
import { ReservationComplete } from "../../Public/pages/ReservationComplete";
import { ReservationConfirm } from "../../Public/pages/ReservationConfirm";
import { ReservationDetail } from "../../Public/pages/ReservationDetail";
import { ReservationHistory } from "../../Public/pages/ReservationHistory";

const pages = {
    home: Home,
    about: About,
    pricing: Pricing,
    experiences: Experiences,
    area: Area,
    faq: FAQ,
    news: NewsList,
    terms: FixedPage,
    privacy: FixedPage,
    reservation: Reservation,
    "reservation-detail": ReservationDetail,
    "reservation-confirm": ReservationConfirm,
    "reservation-complete": ReservationComplete,
    login: Login,
    register: Register,
    contact: Contact,
    dayuse: DayUse,
    "dayuse-login": DayUseLogin,
    "dayuse-register": DayUseRegister,
    "dayuse-mypage": DayUseMyPage,
    "dayuse-reservation": DayUseReservation,
    "dayuse-terms": FixedPage,
    mypage: MyPage,
    "reservation-history": ReservationHistory,
    "password-reset": PasswordReset,
};

const titles: Record<keyof typeof pages, string> = {
    home: "貸別荘エルボスケ",
    about: "施設紹介 | 貸別荘エルボスケ",
    pricing: "料金案内 | 貸別荘エルボスケ",
    experiences: "体験プログラム | 貸別荘エルボスケ",
    area: "周辺情報 | 貸別荘エルボスケ",
    faq: "よくある質問 | 貸別荘エルボスケ",
    news: "お知らせ一覧 | 貸別荘エルボスケ",
    terms: "利用規約 | 貸別荘エルボスケ",
    privacy: "個人情報取り扱い | 貸別荘エルボスケ",
    reservation: "ご予約 | 貸別荘エルボスケ",
    "reservation-detail": "予約詳細 | 貸別荘エルボスケ",
    "reservation-confirm": "予約確認 | 貸別荘エルボスケ",
    "reservation-complete": "予約完了 | 貸別荘エルボスケ",
    login: "ログイン | 貸別荘エルボスケ",
    register: "会員登録 | 貸別荘エルボスケ",
    contact: "お問い合わせ | 貸別荘エルボスケ",
    dayuse: "時間貸しカフェ | 貸別荘エルボスケ",
    "dayuse-login": "時間貸しログイン | 貸別荘エルボスケ",
    "dayuse-register": "時間貸し会員登録 | 貸別荘エルボスケ",
    "dayuse-mypage": "時間貸しマイページ | 貸別荘エルボスケ",
    "dayuse-reservation": "時間貸し予約 | 貸別荘エルボスケ",
    "dayuse-terms": "時間貸し利用規約 | 貸別荘エルボスケ",
    mypage: "マイページ | 貸別荘エルボスケ",
    "reservation-history": "予約履歴 | 貸別荘エルボスケ",
    "password-reset": "パスワード再設定 | 貸別荘エルボスケ",
};

export default function PublicPage({
    page,
    isTestEnvironment,
}: {
    page: keyof typeof pages;
    isTestEnvironment: boolean;
}) {
    const { props } = usePage<{
        maintenance?: {
            isActive: boolean;
            maintenanceType: string;
            startTime?: string;
            endTime?: string;
            reason?: string;
            message: string;
            scope: string;
            lineOfficialAccount?: string;
            alertLevel: string;
        } | null;
    }>();
    const maintenance = props.maintenance;
    const CurrentPage = pages[page] ?? Home;

    // メンテナンス中の場合は、スコープに関係なくすべてのページでメンテナンスページを表示
    const shouldShowMaintenancePage = maintenance?.isActive;

    return (
        <AuthProvider>
            <Head title={titles[page] ?? titles.home} />
            {isTestEnvironment && (
                <Head>
                    <meta
                        name="robots"
                        content="noindex, nofollow, noarchive"
                    />
                </Head>
            )}
            {/* メンテナンス中の場合は、メンテナンスページのみ表示 */}
            {shouldShowMaintenancePage ? (
                <MaintenancePage {...maintenance} />
            ) : page.startsWith("dayuse") ? (
                <>
                    {maintenance && (
                        <div className="p-4 max-w-full">
                            <MaintenanceAlert {...maintenance} />
                        </div>
                    )}
                    <CurrentPage />
                </>
            ) : (
                <Layout>
                    {maintenance && <MaintenanceAlert {...maintenance} />}
                    <CurrentPage />
                </Layout>
            )}
        </AuthProvider>
    );
}
