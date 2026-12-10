import { router, usePage } from "@inertiajs/react";
import { useState } from "react";
import { DayUseHeader } from "../components/DayUseHeader";
import { useAuth } from "../context/AuthContext";
import { Link } from "../router";
import "../../../css/dayuse.css";

const defaultPlans = [
    {
        key: "morning",
        name: "午前プラン",
        time: "9:00 〜 12:00（3時間）",
        tickets: 1,
        price: "2,000円",
    },
    {
        key: "afternoon",
        name: "午後プラン",
        time: "13:00 〜 16:00（3時間）",
        tickets: 1,
        price: "2,000円",
    },
    {
        key: "full_day",
        name: "1日ゆったりプラン",
        time: "9:00 〜 16:00（7時間）",
        tickets: 2,
        price: "4,000円",
    },
] as const;

type DayUseProps = {
    dayUseIsLodgingBooked?: boolean;
    dayUseIsBooked?: boolean;
    dayUseAfternoonOnly?: boolean;
    dayUseAfterCancellationClosed?: boolean;
    dayUseSetting?: {
        morningTicketCount: number;
        afternoonTicketCount: number;
        fullDayTicketCount: number;
        ticketUnitPrice: number;
        winterStartMonth: number;
        winterEndMonth: number;
    } | null;
    images?: Record<string, { url: string }>;
    news?: Array<{
        id: number;
        title: string;
        content: string;
        publish_date: string;
    }>;
};

export function DayUse() {
    const {
        dayUseIsLodgingBooked = false,
        dayUseIsBooked = false,
        dayUseAfternoonOnly = false,
        dayUseAfterCancellationClosed = false,
        dayUseSetting,
        images = {},
        news = [],
    } = usePage<DayUseProps>().props;
    const { isLoggedIn } = useAuth();
    const [selectedPlan, setSelectedPlan] = useState<
        (typeof plans)[number] | null
    >(null);
    const [authMode, setAuthMode] = useState<"register" | "login">("register");
    const today = new Date();
    const japanTimeParts = new Intl.DateTimeFormat("ja-JP", {
        timeZone: "Asia/Tokyo",
        month: "numeric",
        hour: "2-digit",
        hour12: false,
    }).formatToParts(today);
    const japanHour = Number(
        japanTimeParts.find((part) => part.type === "hour")?.value ?? "0",
    );
    const month = Number(
        japanTimeParts.find((part) => part.type === "month")?.value,
    );
    const winterStartMonth = dayUseSetting?.winterStartMonth ?? 12;
    const winterEndMonth = dayUseSetting?.winterEndMonth ?? 3;
    const isWinter =
        winterStartMonth <= winterEndMonth
            ? month >= winterStartMonth && month <= winterEndMonth
            : month >= winterStartMonth || month <= winterEndMonth;
    const businessStartMonth = (winterEndMonth % 12) + 1;
    const businessEndMonth = ((winterStartMonth + 10) % 12) + 1;
    const winterPeriodLabel = `${winterStartMonth}月〜${winterEndMonth}月`;
    const businessPeriodLabel = `${businessStartMonth}月〜${businessEndMonth}月`;
    const dateLabel = new Intl.DateTimeFormat("ja-JP", {
        timeZone: "Asia/Tokyo",
        year: "numeric",
        month: "long",
        day: "numeric",
        weekday: "short",
    }).format(today);
    const bookingUnavailable =
        isWinter ||
        dayUseIsLodgingBooked ||
        dayUseIsBooked ||
        dayUseAfterCancellationClosed ||
        japanHour >= 13;
    const ticketUnitPrice = dayUseSetting?.ticketUnitPrice ?? 2000;
    const plans = defaultPlans.map((plan) => {
        const tickets =
            plan.name === "午前プラン"
                ? (dayUseSetting?.morningTicketCount ?? 1)
                : plan.name === "午後プラン"
                  ? (dayUseSetting?.afternoonTicketCount ?? 1)
                  : (dayUseSetting?.fullDayTicketCount ?? 2);
        const price = tickets * ticketUnitPrice;
        return {
            ...plan,
            unavailable:
                (japanHour >= 9 &&
                    (plan.key === "morning" || plan.key === "full_day")) ||
                (japanHour >= 13 && plan.key === "afternoon") ||
                (dayUseAfternoonOnly && plan.key !== "afternoon"),
            tickets,
            price: `${price.toLocaleString("ja-JP")}円`,
        };
    });
    const selectPlan = (plan: (typeof plans)[number]) => {
        if (isLoggedIn) {
            router.visit(`/dayuse/reservation?plan=${plan.key}`);
            return;
        }

        setSelectedPlan(plan);
    };

    return (
        <div className="dayuse-page">
            <DayUseHeader
                scrollToTop
                buttonTo={isLoggedIn ? "/dayuse/mypage" : "/dayuse/login"}
                buttonLabel={isLoggedIn ? "マイページ" : "ログイン / 登録"}
            />

            <main id="top">
                <section
                    className="dayuse-hero"
                    style={
                        images["dayuse.hero"]?.url
                            ? {
                                  backgroundImage: `linear-gradient(rgba(62, 47, 40, 0.48), rgba(62, 47, 40, 0.68)), url("${images["dayuse.hero"].url}")`,
                              }
                            : undefined
                    }
                >
                    <span className="dayuse-hero-badge">
                        営業期間：{businessPeriodLabel}（当日限定・一棟貸切）
                    </span>
                    <h1>
                        森のログハウスで、
                        <br />
                        のんびりお茶の時間を。
                    </h1>
                    <p>
                        長野県阿南町新野・巣山湖畔。宿泊予約のない日だけ、あなただけのプライベートカフェとしてご利用いただけます。
                    </p>
                    <a href="#booking" className="dayuse-button dayuse-button-caramel">
                        本日の空き枠を見る
                    </a>
                </section>

                <section id="booking" className="dayuse-container">
                    <div className="dayuse-section-header">
                        <span>TODAY'S RESERVATION</span>
                        <h2>本日の時間貸し予約</h2>
                    </div>

                    <div className="dayuse-care-notice" style={{ marginBottom: "1.5rem", backgroundColor: "#faf5e8", padding: "1rem 1.5rem", borderRadius: "0.25rem" }}>
                        <p style={{ margin: "0", fontSize: "0.95rem", color: "#555" }}>
                            🌿 自然豊かな環境のため、羽アリやカマドウマなどの虫が出てくることがあります。虫が出てきた場合は、優しくホウキで室外へ出していただきますようお願いいたします。
                        </p>
                    </div>

                    {isWinter ? (
                        <div className="dayuse-winter-card">
                            <span>
                                ❄️ 冬季休業期間（{winterPeriodLabel}）
                            </span>
                            <h3>現在、冬季休業中です</h3>
                            <p>
                                {winterPeriodLabel}
                                は積雪や路面凍結によりログハウスまでの道中が危険なため、時間貸しの営業をお休みしています。
                            </p>
                            <strong>
                                {businessStartMonth}
                                月より営業を再開します。お会いできるのを楽しみにしています。
                            </strong>
                        </div>
                    ) : (
                        <>
                            <div className="dayuse-today-banner">
                                <div>
                                    <small>ご利用可能日（当日のみ）</small>
                                    <strong>{dateLabel}</strong>
                                </div>
                                <span
                                    className={
                                        dayUseIsLodgingBooked ||
                                        dayUseIsBooked
                                            ? "dayuse-status-pill is-unavailable"
                                            : "dayuse-status-pill"
                                    }
                                >
                                    {dayUseIsLodgingBooked
                                        ? "本日 宿泊予約あり"
                                        : dayUseIsBooked
                                          ? "本日 時間貸し予約あり"
                                          : "● 本日予約受付中"}
                                </span>
                            </div>

                            {dayUseIsLodgingBooked ||
                            dayUseIsBooked ||
                            dayUseAfterCancellationClosed ? (
                                <div className="dayuse-winter-card dayuse-booked-card">
                                    <h3>本日は時間貸しをご利用いただけません</h3>
                                    <p>
                                        {dayUseIsLodgingBooked
                                            ? "本日は宿泊予約が入っているため、時間貸し枠はすべて停止しています。"
                                            : dayUseIsBooked
                                              ? "本日はすでに時間貸し予約が入っているため、追加予約はできません。"
                                              : "午後13:00を過ぎたため、本日の新規予約はできません。"}
                                    </p>
                                </div>
                            ) : (
                                <>
                                    <div className="dayuse-payment-notice">
                                        <strong>🎫 ご利用料金・回数券について</strong>
                                        <p>
                                            ・<b>初回のみ無料</b>でお試しいただけます。
                                            <br />
                                            ・2回目以降は、回数券に
                                            <b>「フルネーム」と「利用日付」</b>
                                            を記入の上、現地の回収箱へお入れください。
                                            <br />
                                            ・複数人でのご利用も可能です。利用者のうちお一人が回収箱へ必要枚数の回数券をお入れいただければ、料金を複数人で分けてご負担いただいても問題ありません。
                                            <br />
                                            <small>
                                                ※回数券をお忘れの場合は、後日お持ちいただく形（後払い）で大丈夫です。
                                            </small>
                                        </p>
                                        <div className="dayuse-ticket-box">
                                            <strong>
                                                回数券（6枚綴り）：
                                                {(
                                                    ticketUnitPrice * 6
                                                ).toLocaleString("ja-JP")}
                                                円
                                            </strong>
                                            <small>
                                                ※1枚あたり
                                                {ticketUnitPrice.toLocaleString(
                                                    "ja-JP",
                                                )}
                                                円 ／
                                                サービス（割引）なし ／ 有効期限なし
                                            </small>
                                        </div>
                                        <TicketExample />
                                    </div>

                                    <div className="dayuse-plan-list">
                                        {plans.map((plan) => (
                                            <article
                                                className="dayuse-plan-card"
                                                key={plan.name}
                                            >
                                                <div className="dayuse-plan-top">
                                                    <div>
                                                        <h3>{plan.name}</h3>
                                                        <p>{plan.time}</p>
                                                        <span>初回無料</span>
                                                    </div>
                                                    <div className="dayuse-plan-price">
                                                        回数券 {plan.tickets}枚
                                                        <small>
                                                            （{plan.price}相当）
                                                        </small>
                                                    </div>
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dayuse-button dayuse-button-primary"
                                                    onClick={() =>
                                                        selectPlan(plan)
                                                    }
                                                    disabled={
                                                        plan.unavailable
                                                    }
                                                >
                                                    {plan.unavailable
                                                        ? "受付終了"
                                                        : "この時間で予約する"}
                                                </button>
                                            </article>
                                        ))}
                                    </div>
                                </>
                            )}
                        </>
                    )}
                </section>

                <section className="dayuse-container dayuse-news-container">
                    <div className="dayuse-news-box">
                        <h2>📢 時間貸しカフェからのお知らせ</h2>
                        <p className="dayuse-care-notice">
                            皆さまに気軽にご利用いただくため、時間貸しの料金を抑えて運営しています。ご利用後は、次にお越しになる方も気持ちよく過ごせるよう、使われた場所をなるべく綺麗な状態に整えていただきますようお願いいたします。
                        </p>
                        <ul>
                            {news.length > 0 ? (
                                news.map((item) => (
                                    <li key={item.id}>
                                        <time>
                                            {item.publish_date.replaceAll(
                                                "-",
                                                ".",
                                            )}
                                        </time>
                                        <strong>{item.title}</strong>
                                        <span>{item.content}</span>
                                    </li>
                                ))
                            ) : (
                                <li>
                                    現在、お知らせはありません。
                                </li>
                            )}
                        </ul>
                    </div>
                </section>

                <section id="features" className="dayuse-features">
                    <div className="dayuse-container">
                        <div className="dayuse-section-header">
                            <span>CAFE & RELAX</span>
                            <h2>森のカフェの楽しみ方</h2>
                        </div>
                        <div className="dayuse-feature-grid">
                            <Feature
                                icon="☕"
                                title="お好きな飲み物で"
                                text="キッチン・ケトル完備。お気に入りの珈琲や紅茶を持ち込んで、湖を眺めながら一息。"
                            />
                            <Feature
                                icon="🌡️"
                                title="石油ストーブ＆エアコン"
                                text="短時間でもお部屋を快適に。薪ストーブは使用せず、石油ストーブとエアコンをご用意しています。"
                            />
                            <Feature
                                icon="💻"
                                title="Wi-Fi完備で仕事も"
                                text="静かな森の中でのテレワークや、少人数の打ち合わせにも最適です。"
                            />
                            <Feature
                                icon="👥"
                                title="複数人でのご利用OK"
                                text="ご家族やお仲間同士でもご利用いただけます。代表の方が必要枚数の回数券を回収箱へお入れいただければ、利用料を分け合うことも可能です。"
                            />
                        </div>
                    </div>
                </section>

                <section id="contact" className="dayuse-container">
                    <div className="dayuse-section-header">
                        <span>CONTACT</span>
                        <h2>お問合せ</h2>
                    </div>
                    <div className="dayuse-contact-card">
                        <h3>お困りの際はLINE公式へ</h3>
                        <p>
                            ご利用中のトラブルやご不明な点は、El Bosque
                            公式LINEよりお気軽にご連絡ください。
                        </p>
                        <ul>
                            <li>当日の鍵の開け方や入室方法が分からない</li>
                            <li>
                                エアコンや石油ストーブなどの設備の不具合
                            </li>
                            <li>回数券を忘れた場合の後日持参のご相談</li>
                            <li>その他、急なキャンセルや時間変更について</li>
                        </ul>
                        <a
                            href="https://lin.ee/z1AUSno"
                            target="_blank"
                            rel="noopener noreferrer"
                            className="dayuse-button dayuse-button-line"
                        >
                            LINE公式アカウントで問い合わせる
                        </a>
                    </div>
                </section>
            </main>

            <nav className="dayuse-bottom-nav" aria-label="時間貸しメニュー">
                <a href="#booking">
                    <span>📅</span>当日予約
                </a>
                <a href="#features">
                    <span>☕</span>楽しみ方
                </a>
                <a href="#contact">
                    <span>💬</span>お問合せ
                </a>
                <Link to={isLoggedIn ? "/dayuse/mypage" : "/dayuse/login"}>
                    <span>👤</span>
                    {isLoggedIn ? "マイページ" : "会員"}
                </Link>
            </nav>

            {selectedPlan &&
                !bookingUnavailable &&
                !isLoggedIn && (
                <div
                    className="dayuse-modal-overlay"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="dayuse-auth-title"
                    onClick={() => setSelectedPlan(null)}
                >
                    <div
                        className="dayuse-modal"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <button
                            type="button"
                            className="dayuse-modal-close"
                            aria-label="閉じる"
                            onClick={() => setSelectedPlan(null)}
                        >
                            ×
                        </button>
                        <h2 id="dayuse-auth-title">会員登録 / ログイン</h2>
                        <div className="dayuse-selected-plan">
                            <strong>選択中のプラン</strong>
                            <span>
                                {selectedPlan.name}（{selectedPlan.time}）
                            </span>
                            <small>
                                初回無料 ／ 2回目以降は回数券{" "}
                                {selectedPlan.tickets}
                                枚（現地回収箱へ）
                            </small>
                        </div>
                        <div className="dayuse-tabs">
                            <button
                                type="button"
                                className={
                                    authMode === "register" ? "is-active" : ""
                                }
                                onClick={() => setAuthMode("register")}
                            >
                                新規会員登録
                            </button>
                            <button
                                type="button"
                                className={
                                    authMode === "login" ? "is-active" : ""
                                }
                                onClick={() => setAuthMode("login")}
                            >
                                ログイン
                            </button>
                        </div>
                        <div className="dayuse-modal-notice">
                            最初にメールアドレスをご入力ください。宿泊サイトに登録済みの場合は、同じ会員情報でログインできます。
                        </div>
                        <Link
                            to={
                                `${authMode === "register" ? "/dayuse/register" : "/dayuse/login"}?redirect=${encodeURIComponent(
                                    `/dayuse/reservation?plan=${selectedPlan.key}`,
                                )}`
                            }
                            className="dayuse-button dayuse-button-primary"
                        >
                            {authMode === "register"
                                ? "会員登録へ進む"
                                : "ログインへ進む"}
                        </Link>
                    </div>
                </div>
            )}
        </div>
    );
}

function TicketExample() {
    return (
        <div         className="dayuse-ticket-example">
            <span>▼ 回数券のご記入例</span>
            <svg
                viewBox="0 0 340 130"
                role="img"
                aria-label="回数券にフルネームと利用日付を記入する例"
            >
                <rect
                    x="4"
                    y="4"
                    width="332"
                    height="122"
                    rx="10"
                    fill="#fff"
                    stroke="#C88A55"
                    strokeWidth="1.5"
                />
                <rect
                    x="4"
                    y="4"
                    width="76"
                    height="122"
                    rx="10"
                    fill="#4A6B53"
                />
                <rect x="70" y="4" width="10" height="122" fill="#4A6B53" />
                <text x="42" y="55" fill="#fff" fontSize="11" fontWeight="bold" textAnchor="middle">
                    El Bosque
                </text>
                <text x="42" y="73" fill="#e8f0ea" fontSize="9.5" textAnchor="middle">
                    時間貸し回数券
                </text>
                <text x="42" y="92" fill="#faf6f0" fontSize="10.5" fontWeight="bold" textAnchor="middle">
                    1回分
                </text>
                <text x="96" y="25" fill="#66554b" fontSize="10" fontWeight="bold">
                    ※ご記入の上、回収箱へお入れください
                </text>
                <text x="96" y="52" fill="#3e2f28" fontSize="11" fontWeight="bold">
                    お名前：
                </text>
                <rect
                    x="142"
                    y="36"
                    width="176"
                    height="24"
                    rx="4"
                    fill="#faf6f0"
                    stroke="#c0564b"
                    strokeWidth="1.2"
                    strokeDasharray="3 2"
                />
                <text x="152" y="52" fill="#c0564b" fontSize="12.5" fontWeight="bold">
                    新野 花子
                </text>
                <text x="96" y="88" fill="#3e2f28" fontSize="11" fontWeight="bold">
                    利用日：
                </text>
                <rect
                    x="142"
                    y="72"
                    width="176"
                    height="24"
                    rx="4"
                    fill="#faf6f0"
                    stroke="#c0564b"
                    strokeWidth="1.2"
                    strokeDasharray="3 2"
                />
                <text x="152" y="88" fill="#c0564b" fontSize="12.5" fontWeight="bold">
                    2026年 5月 15日
                </text>
                <text x="96" y="114" fill="#66554b" fontSize="9">
                    有効期限なし ／ 1日プランは2枚利用
                </text>
            </svg>
        </div>
    );
}

function Feature({
    icon,
    title,
    text,
}: {
    icon: string;
    title: string;
    text: string;
}) {
    return (
        <article className="dayuse-feature">
            <span>{icon}</span>
            <h3>{title}</h3>
            <p>{text}</p>
        </article>
    );
}
