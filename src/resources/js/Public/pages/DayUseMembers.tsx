import { router, usePage } from "@inertiajs/react";
import {
    useState,
    type CSSProperties,
    type FormEvent,
    type ReactNode,
} from "react";
import { FaPlus, FaTrashAlt } from "react-icons/fa";
import { normalizeNicknameInput } from "../../utils/normalizeNickname";
import { BirthDatePicker } from "../components/BirthDatePicker";
import { DayUseHeader } from "../components/DayUseHeader";
import { useAuth, type UserProfile } from "../context/AuthContext";
import {
    FAMILY_BIRTH_YEAR_OPTIONS,
    getApproximateAge,
} from "../data/familyBirthYears";
import { PREFECTURES, getCities } from "../data/japanLocations";
import { Link, useSearchParams } from "../router";
import "../../../css/dayuse.css";

const dayUsePickerStyle: CSSProperties = {
    width: "100%",
    padding: "13px 14px",
    border: "1px solid #cfc0b0",
    borderRadius: "8px",
    background: "#faf6f0",
    color: "#3e2f28",
    fontSize: "16px",
};

function DayUseAccountShell({
    title,
    subtitle,
    children,
}: {
    title: string;
    subtitle: string;
    children: ReactNode;
}) {
    return (
        <div className="dayuse-page dayuse-account-page">
            <DayUseHeader
                buttonTo="/dayuse"
                buttonLabel="時間貸しトップ"
            />
            <main>
                <section className="dayuse-account-hero">
                    <span>DAY USE MEMBER</span>
                    <h1>{title}</h1>
                    <p>{subtitle}</p>
                </section>
                <section className="dayuse-account-container">{children}</section>
            </main>
        </div>
    );
}

export function DayUseLogin() {
    const [searchParams] = useSearchParams();
    const redirect = searchParams.get("redirect") || "/dayuse/mypage";
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [error, setError] = useState("");
    const { login } = useAuth();

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        setError("");
        login(email, password, redirect, setError);
    };

    return (
        <DayUseAccountShell
            title="時間貸しログイン"
            subtitle="宿泊サイトとは別に、時間貸し専用のログイン状態で管理します。"
        >
            <form className="dayuse-account-card" onSubmit={handleSubmit}>
                <h2>会員ログイン</h2>
                <p className="dayuse-account-intro">
                    宿泊サイトで登録済みの会員情報も、そのままご利用いただけます。
                </p>
                {error && <p className="dayuse-account-error">{error}</p>}
                <label className="dayuse-form-label">
                    メールアドレス
                    <input
                        type="email"
                        value={email}
                        onChange={(event) => setEmail(event.target.value)}
                        autoComplete="email"
                        required
                    />
                </label>
                <label className="dayuse-form-label">
                    パスワード
                    <input
                        type="password"
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                        autoComplete="current-password"
                        required
                    />
                </label>
                <button
                    type="submit"
                    className="dayuse-button dayuse-button-primary"
                >
                    ログイン
                </button>
            </form>
            <div className="dayuse-account-link-card">
                <strong>初めてのご利用ですか？</strong>
                <p>時間貸し専用の画面から会員登録を行えます。</p>
                <Link
                    to={`/dayuse/register?redirect=${encodeURIComponent(redirect)}`}
                    className="dayuse-button dayuse-button-caramel"
                >
                    会員登録へ進む
                </Link>
            </div>
        </DayUseAccountShell>
    );
}

export function DayUseReservation() {
    const { reservationPlan, dayUseSetting, errors = {} } = usePage<{
        reservationPlan: "morning" | "afternoon" | "full_day";
        dayUseSetting?: {
            morningTicketCount: number;
            afternoonTicketCount: number;
            fullDayTicketCount: number;
        };
        errors?: Record<string, string>;
    }>().props;
    const [termsAccepted, setTermsAccepted] = useState(false);
    const plan = {
        morning: {
            name: "午前プラン",
            time: "9:00〜12:00",
            tickets: dayUseSetting?.morningTicketCount ?? 1,
        },
        afternoon: {
            name: "午後プラン",
            time: "13:00〜16:00",
            tickets: dayUseSetting?.afternoonTicketCount ?? 1,
        },
        full_day: {
            name: "1日ゆったりプラン",
            time: "9:00〜16:00",
            tickets: dayUseSetting?.fullDayTicketCount ?? 2,
        },
    }[reservationPlan];
    const dateLabel = new Intl.DateTimeFormat("ja-JP", {
        timeZone: "Asia/Tokyo",
        year: "numeric",
        month: "long",
        day: "numeric",
        weekday: "short",
    }).format(new Date());

    return (
        <DayUseAccountShell
            title="時間貸し予約"
            subtitle="選択した時間帯と本日の利用内容をご確認ください。"
        >
            <section className="dayuse-account-card">
                <span className="dayuse-step-label">予約内容</span>
                <h2>{plan.name}</h2>
                <dl className="dayuse-profile-list">
                    <div>
                        <dt>利用日</dt>
                        <dd>{dateLabel}</dd>
                    </div>
                    <div>
                        <dt>利用時間</dt>
                        <dd>{plan.time}</dd>
                    </div>
                    <div>
                        <dt>必要回数券</dt>
                        <dd>{plan.tickets}枚（初回利用は無料）</dd>
                    </div>
                </dl>
            </section>
            <div className="dayuse-cancel-notice">
                <strong>キャンセル・料金について</strong>
                <p>
                    予約確定から2時間以内であれば、時間貸しマイページからキャンセルできます。
                </p>
                <p>
                    確定から2時間を超えた場合はキャンセルできず、料金が発生します。
                </p>
            </div>
            <label className="dayuse-consent">
                <input
                    type="checkbox"
                    checked={termsAccepted}
                    onChange={(event) => setTermsAccepted(event.target.checked)}
                    aria-invalid={!!errors.termsAccepted}
                />
                <span>
                    <Link to="/dayuse/terms">時間貸し利用規約</Link>
                    に同意します
                    <DayUseRequired />
                </span>
            </label>
            {errors.plan && (
                <p className="dayuse-account-error">{errors.plan}</p>
            )}
            {errors.termsAccepted && (
                <p className="dayuse-account-error">{errors.termsAccepted}</p>
            )}
            <div className="dayuse-reservation-actions">
                <Link
                    to="/dayuse"
                    className="dayuse-button dayuse-button-outline"
                >
                    プランを選び直す
                </Link>
                <button
                    type="button"
                    className="dayuse-button dayuse-button-primary"
                    disabled={!termsAccepted}
                    onClick={() =>
                        router.post("/dayuse/reservations", {
                            plan: reservationPlan,
                            termsAccepted,
                        })
                    }
                >
                    予約を確定する
                </button>
            </div>
        </DayUseAccountShell>
    );
}

type RegistrationProps = {
    registration?: { email: string | null };
    errors?: Record<string, string>;
};

function DayUseRequired() {
    return <span className="dayuse-required">必須</span>;
}

export function DayUseRegister() {
    const [searchParams] = useSearchParams();
    const redirect = searchParams.get("redirect") || "/dayuse/mypage";
    const { registration, errors = {} } = usePage<RegistrationProps>().props;
    const verifiedEmail = registration?.email ?? "";
    const [email, setEmail] = useState(verifiedEmail);
    const [emailSent, setEmailSent] = useState(false);
    const [emailError, setEmailError] = useState("");
    const [registerError, setRegisterError] = useState("");
    const [privacyAccepted, setPrivacyAccepted] = useState(false);
    const { sendRegistrationEmail, register } = useAuth();
    const [profile, setProfile] = useState({
        nickname: "",
        phone: "",
        password: "",
        passwordConfirm: "",
        prefecture: "",
        city: "",
        birthDate: "",
        hasPet: "none",
        petBreed: "",
        petBreed2: "",
        hasFamily: "individual",
        familyBirthYears: [] as string[],
        concerns: "",
        howFound: "",
        expectations: "",
    });

    const updateProfileField = (
        name: keyof Omit<typeof profile, "familyBirthYears">,
        value: string,
    ) => {
        if (name === "hasFamily") {
            setProfile((current) => ({
                ...current,
                hasFamily: value,
                familyBirthYears:
                    value === "family"
                        ? current.familyBirthYears.length > 0
                            ? current.familyBirthYears
                            : [""]
                        : [],
            }));
            return;
        }

        setProfile((current) => ({ ...current, [name]: value }));
    };

    const handleEmailSubmit = (event: FormEvent) => {
        event.preventDefault();
        setEmailError("");
        sendRegistrationEmail(
            email,
            () => setEmailSent(true),
            (message) => setEmailError(message),
            redirect,
        );
    };

    const handleProfileSubmit = (event: FormEvent) => {
        event.preventDefault();
        setRegisterError("");

        if (!privacyAccepted) {
            setRegisterError("個人情報の取り扱いに同意してください。");
            return;
        }

        const passwordIsValid =
            Array.from(profile.password).length >= 8 &&
            /[A-Z]/.test(profile.password) &&
            /[a-z]/.test(profile.password) &&
            /[0-9]/.test(profile.password) &&
            /[\p{S}\p{P}]/u.test(profile.password);

        if (!passwordIsValid) {
            setRegisterError(
                "パスワードは大文字・小文字の英字、数字、記号を含む8文字以上で入力してください。",
            );
            return;
        }

        if (profile.password !== profile.passwordConfirm) {
            setRegisterError("パスワードが一致しません。");
            return;
        }

        const userProfile: UserProfile = {
            nickname: normalizeNicknameInput(profile.nickname),
            email: verifiedEmail,
            phone: profile.phone,
            password: profile.password,
            birthDate: profile.birthDate,
            prefecture: profile.prefecture,
            city: profile.city,
            hasPet: profile.hasPet,
            petBreed: profile.petBreed,
            petBreed2: profile.petBreed2 || undefined,
            hasFamily: profile.hasFamily,
            familyBirthYears: profile.familyBirthYears.filter(Boolean),
            concerns: profile.concerns,
            howFound: profile.howFound,
            expectations: profile.expectations,
        };

        register(
            { ...userProfile, privacyAccepted },
            redirect,
            () => {},
            (message) => setRegisterError(message),
        );
    };

    return (
        <DayUseAccountShell
            title="時間貸し会員登録"
            subtitle="宿泊会員と同じ情報を共有し、時間貸し専用のログイン状態でご利用いただけます。"
        >
            {!verifiedEmail ? (
                <form
                    className="dayuse-account-card"
                    onSubmit={handleEmailSubmit}
                    noValidate
                >
                    <span className="dayuse-step-label">STEP 1 / 2</span>
                    <h2>メールアドレスの登録</h2>
                    <p className="dayuse-account-intro">
                        最初にメールアドレスをご入力ください。宿泊サイトの会員として登録済みの場合は、時間貸しログイン画面へお進みください。
                    </p>
                    {emailSent && (
                        <p className="dayuse-account-success">
                            確認メールを送信しました。メール内のURLから本登録へ進んでください。
                        </p>
                    )}
                    {emailError && (
                        <div className="dayuse-account-error">
                            <p>{emailError}</p>
                            <Link
                                to={`/dayuse/login?redirect=${encodeURIComponent(redirect)}`}
                            >
                                ログイン画面へ
                            </Link>
                        </div>
                    )}
                    {errors.email && (
                        <p className="dayuse-account-error">{errors.email}</p>
                    )}
                    <label className="dayuse-form-label">
                        <span>
                            メールアドレス <DayUseRequired />
                        </span>
                        <input
                            type="email"
                            value={email}
                            onChange={(event) => setEmail(event.target.value)}
                            autoComplete="email"
                            required
                            aria-invalid={!!errors.email}
                        />
                    </label>
                    <button
                        type="submit"
                        className="dayuse-button dayuse-button-primary"
                    >
                        確認メールを送信
                    </button>
                </form>
            ) : (
                <form
                    className="dayuse-account-card"
                    onSubmit={handleProfileSubmit}
                    noValidate
                >
                    <span className="dayuse-step-label">STEP 2 / 2</span>
                    <h2>会員情報の入力</h2>
                    <p className="dayuse-account-intro">
                        登録メール：<strong>{verifiedEmail}</strong>
                    </p>
                    {registerError && (
                        <p className="dayuse-account-error">
                            {registerError}
                        </p>
                    )}
                    {Object.keys(errors).length > 0 && (
                        <div className="dayuse-account-error">
                            入力内容をご確認のうえ、もう一度お試しください。
                        </div>
                    )}
                    <div className="dayuse-form-grid">
                        <label className="dayuse-form-label">
                            <span>
                                ニックネーム <DayUseRequired />
                            </span>
                            <input
                                type="text"
                                value={profile.nickname}
                                onChange={(event) =>
                                    updateProfileField(
                                        "nickname",
                                        event.target.value,
                                    )
                                }
                                placeholder="例：たろう"
                                required
                                aria-invalid={!!errors.nickname}
                            />
                            <small>
                                半角カタカナと小文字・全角英字は保存時に自動変換されます。
                            </small>
                            <DayUseFieldError error={errors.nickname} />
                        </label>
                        <label className="dayuse-form-label">
                            <span>
                                電話番号 <DayUseRequired />
                            </span>
                            <input
                                type="tel"
                                value={profile.phone}
                                onChange={(event) =>
                                    updateProfileField(
                                        "phone",
                                        event.target.value,
                                    )
                                }
                                placeholder="090-0000-0000"
                                required
                                aria-invalid={!!errors.phone}
                            />
                            <DayUseFieldError error={errors.phone} />
                        </label>
                        <label className="dayuse-form-label">
                            <span>
                                パスワード <DayUseRequired />
                            </span>
                            <input
                                type="password"
                                value={profile.password}
                                onChange={(event) =>
                                    updateProfileField(
                                        "password",
                                        event.target.value,
                                    )
                                }
                                autoComplete="new-password"
                                placeholder="大文字・小文字・数字・記号を含む8文字以上"
                                minLength={8}
                                required
                                aria-invalid={!!errors.password}
                            />
                            <small>
                                大文字・小文字の英字、数字、記号を含む8文字以上
                            </small>
                            <DayUseFieldError error={errors.password} />
                        </label>
                        <label className="dayuse-form-label">
                            <span>
                                パスワード（確認） <DayUseRequired />
                            </span>
                            <input
                                type="password"
                                value={profile.passwordConfirm}
                                onChange={(event) =>
                                    updateProfileField(
                                        "passwordConfirm",
                                        event.target.value,
                                    )
                                }
                                autoComplete="new-password"
                                placeholder="もう一度入力してください"
                                minLength={8}
                                required
                                aria-invalid={!!errors.password_confirmation}
                            />
                            {profile.password &&
                                profile.passwordConfirm &&
                                profile.password !==
                                    profile.passwordConfirm && (
                                    <small className="dayuse-field-error">
                                        パスワードが一致しません
                                    </small>
                                )}
                            <DayUseFieldError
                                error={errors.password_confirmation}
                            />
                        </label>
                        <label className="dayuse-form-label">
                            都道府県
                            <select
                                value={profile.prefecture}
                                onChange={(event) => {
                                    updateProfileField(
                                        "prefecture",
                                        event.target.value,
                                    );
                                    updateProfileField("city", "");
                                }}
                            >
                                <option value="">選択してください</option>
                                {PREFECTURES.map((prefecture) => (
                                    <option
                                        key={prefecture}
                                        value={prefecture}
                                    >
                                        {prefecture}
                                    </option>
                                ))}
                            </select>
                            <DayUseFieldError error={errors.prefecture} />
                        </label>
                        <label className="dayuse-form-label">
                            市区町村
                            <select
                                value={profile.city}
                                onChange={(event) =>
                                    updateProfileField(
                                        "city",
                                        event.target.value,
                                    )
                                }
                                disabled={!profile.prefecture}
                            >
                                <option value="">選択してください</option>
                                {getCities(profile.prefecture).map((city) => (
                                    <option key={city} value={city}>
                                        {city}
                                    </option>
                                ))}
                            </select>
                            <DayUseFieldError error={errors.city} />
                        </label>
                        <label className="dayuse-form-label">
                            生年月日
                            <BirthDatePicker
                                value={profile.birthDate}
                                onChange={(value) =>
                                    updateProfileField("birthDate", value)
                                }
                                style={dayUsePickerStyle}
                            />
                            <DayUseFieldError error={errors.birthDate} />
                        </label>
                        <label className="dayuse-form-label">
                            利用形態
                            <select
                                value={profile.hasFamily}
                                onChange={(event) =>
                                    updateProfileField(
                                        "hasFamily",
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="individual">個人</option>
                                <option value="friends">友人</option>
                                <option value="couple">カップル</option>
                                <option value="married">ご夫婦</option>
                                <option value="family">
                                    ご家族（お子さんあり）
                                </option>
                            </select>
                            <DayUseFieldError error={errors.hasFamily} />
                        </label>
                        {profile.hasFamily === "family" && (
                            <div className="dayuse-form-label dayuse-form-wide">
                                ご家族の方の生まれ年
                                <small>
                                    お名前や生年月日は不要です。生まれ年だけご登録ください。
                                </small>
                                <div className="dayuse-family-years">
                                    {profile.familyBirthYears.map(
                                        (birthYear, index) => (
                                            <div key={index}>
                                                <select
                                                    value={birthYear}
                                                    onChange={(event) =>
                                                        setProfile(
                                                            (current) => ({
                                                                ...current,
                                                                familyBirthYears:
                                                                    current.familyBirthYears.map(
                                                                        (
                                                                            year,
                                                                            yearIndex,
                                                                        ) =>
                                                                            yearIndex ===
                                                                            index
                                                                                ? event
                                                                                      .target
                                                                                      .value
                                                                                : year,
                                                                    ),
                                                            }),
                                                        )
                                                    }
                                                    aria-label={`ご家族${index + 1}人目の生まれ年`}
                                                >
                                                    <option value="">
                                                        生まれ年を選択
                                                    </option>
                                                    {FAMILY_BIRTH_YEAR_OPTIONS.map(
                                                        (year) => (
                                                            <option
                                                                key={year}
                                                                value={year}
                                                            >
                                                                {year}年
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                                <span>
                                                    {getApproximateAge(
                                                        birthYear,
                                                    )}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setProfile(
                                                            (current) => ({
                                                                ...current,
                                                                familyBirthYears:
                                                                    current.familyBirthYears.filter(
                                                                        (
                                                                            _,
                                                                            yearIndex,
                                                                        ) =>
                                                                            yearIndex !==
                                                                            index,
                                                                    ),
                                                            }),
                                                        )
                                                    }
                                                    aria-label={`ご家族${index + 1}人目を削除`}
                                                >
                                                    <FaTrashAlt size={12} />
                                                </button>
                                            </div>
                                        ),
                                    )}
                                </div>
                                <DayUseFieldError
                                    error={firstArrayError(
                                        errors,
                                        "familyBirthYears",
                                    )}
                                />
                                <button
                                    type="button"
                                    className="dayuse-family-add"
                                    onClick={() =>
                                        setProfile((current) => ({
                                            ...current,
                                            familyBirthYears: [
                                                ...current.familyBirthYears,
                                                "",
                                            ],
                                        }))
                                    }
                                >
                                    <FaPlus size={11} /> ご家族を追加
                                </button>
                            </div>
                        )}
                        <label className="dayuse-form-label">
                            知ったきっかけ
                            <select
                                value={profile.howFound}
                                onChange={(event) =>
                                    updateProfileField(
                                        "howFound",
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">選択してください</option>
                                <option value="search">検索エンジン</option>
                                <option value="sns">SNS</option>
                                <option value="friend">知人の紹介</option>
                                <option value="media">雑誌・テレビ</option>
                                <option value="other">その他</option>
                            </select>
                            <DayUseFieldError error={errors.howFound} />
                        </label>
                        <label className="dayuse-form-label dayuse-form-wide">
                            利用時の懸念
                            <textarea
                                value={profile.concerns}
                                onChange={(event) =>
                                    updateProfileField(
                                        "concerns",
                                        event.target.value,
                                    )
                                }
                            />
                            <DayUseFieldError error={errors.concerns} />
                        </label>
                        <label className="dayuse-form-label dayuse-form-wide">
                            期待すること
                            <textarea
                                value={profile.expectations}
                                onChange={(event) =>
                                    updateProfileField(
                                        "expectations",
                                        event.target.value,
                                    )
                                }
                            />
                            <DayUseFieldError error={errors.expectations} />
                        </label>
                    </div>
                    <label className="dayuse-consent">
                        <input
                            type="checkbox"
                            checked={privacyAccepted}
                            onChange={(event) =>
                                setPrivacyAccepted(event.target.checked)
                            }
                            aria-invalid={!!errors.privacyAccepted}
                        />
                        <span>
                            <Link to="/privacy">個人情報の取り扱い</Link>
                            を確認し、同意します
                            <DayUseRequired />
                        </span>
                    </label>
                    {errors.privacyAccepted && (
                        <p className="dayuse-account-error">
                            {errors.privacyAccepted}
                        </p>
                    )}
                    <button
                        type="submit"
                        className="dayuse-button dayuse-button-primary"
                        disabled={!privacyAccepted}
                    >
                        会員登録を完了する
                    </button>
                </form>
            )}
        </DayUseAccountShell>
    );
}

type DayUseReservation = {
    id: string;
    dbId: number;
    useDate: string;
    planLabel: string;
    statusLabel: string;
    status: string;
    canCancel: boolean;
    cancelDeadline: string;
};

export function DayUseMyPage() {
    const {
        user,
        logout,
        updateProfile,
        changePassword,
        deleteAccount,
    } = useAuth();
    const {
        reservations = [],
        flash,
        errors = {},
    } = usePage<{
        reservations?: DayUseReservation[];
        flash?: { message?: string };
        errors?: Record<string, string>;
    }>().props;
    const [editOpen, setEditOpen] = useState(false);
    const [form, setForm] = useState({
        phone: user?.phone ?? "",
        prefecture: user?.prefecture ?? "",
        city: user?.city ?? "",
        birthDate: user?.birthDate ?? "",
        hasPet: user?.hasPet ?? "none",
        petBreed: user?.petBreed ?? "",
        petBreed2: user?.petBreed2 ?? "",
        hasFamily: user?.hasFamily ?? "individual",
        familyBirthYears: user?.familyBirthYears ?? [],
        concerns: user?.concerns ?? "",
        howFound: user?.howFound ?? "",
        expectations: user?.expectations ?? "",
    });
    const [passwords, setPasswords] = useState({
        current: "",
        next: "",
        confirmation: "",
    });
    const [passwordError, setPasswordError] = useState("");
    const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);

    if (!user) {
        return null;
    }

    const updateField = (
        name: keyof Omit<typeof form, "familyBirthYears">,
        value: string,
    ) => {
        if (name === "hasFamily") {
            setForm((current) => ({
                ...current,
                hasFamily: value,
                familyBirthYears:
                    value === "family"
                        ? current.familyBirthYears.length > 0
                            ? current.familyBirthYears
                            : [""]
                        : [],
            }));
            return;
        }

        setForm((current) => ({ ...current, [name]: value }));
    };

    const saveProfile = (event: FormEvent) => {
        event.preventDefault();
        updateProfile(
            {
                phone: form.phone,
                prefecture: form.prefecture,
                city: form.city,
                birthDate: form.birthDate,
                hasPet: form.hasPet,
                petBreed: form.petBreed,
                petBreed2: form.petBreed2,
                hasFamily: form.hasFamily,
                familyBirthYears: form.familyBirthYears.filter(Boolean),
                concerns: form.concerns,
                howFound: form.howFound,
                expectations: form.expectations,
            },
            () => setEditOpen(false),
        );
    };

    const savePassword = (event: FormEvent) => {
        event.preventDefault();
        setPasswordError("");
        if (passwords.next !== passwords.confirmation) {
            setPasswordError("新しいパスワードが一致しません。");
            return;
        }
        changePassword(
            passwords.current,
            passwords.next,
            () =>
                setPasswords({
                    current: "",
                    next: "",
                    confirmation: "",
                }),
            () =>
                setPasswordError(
                    "パスワードを変更できませんでした。入力内容をご確認ください。",
                ),
        );
    };

    return (
        <DayUseAccountShell
            title="時間貸しマイページ"
            subtitle={`${user.nickname} 様の時間貸し予約と会員情報を管理できます。`}
        >
            {flash?.message && (
                <p className="dayuse-account-success">{flash.message}</p>
            )}
            <section className="dayuse-account-card">
                <div className="dayuse-account-title-row">
                    <h2>時間貸し予約履歴</h2>
                    <span>{reservations.length}件</span>
                </div>
                {reservations.length > 0 ? (
                    <div className="dayuse-reservation-list">
                        {reservations.map((reservation) => (
                            <article key={reservation.id}>
                                <span>{reservation.statusLabel}</span>
                                <h3>{reservation.useDate}</h3>
                                <p>{reservation.planLabel}</p>
                                <small>予約番号：{reservation.id}</small>
                                {reservation.canCancel && (
                                    <div className="dayuse-cancel-box">
                                        <small className="dayuse-cancel-deadline">
                                            キャンセル期限：
                                            {reservation.cancelDeadline}
                                        </small>
                                        <button
                                            type="button"
                                            className="dayuse-button dayuse-button-cancel"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        "この時間貸し予約をキャンセルしますか？",
                                                    )
                                                ) {
                                                    router.delete(
                                                        `/dayuse/reservations/${reservation.dbId}`,
                                                    );
                                                }
                                            }}
                                        >
                                            予約をキャンセルする
                                        </button>
                                    </div>
                                )}
                                {!reservation.canCancel &&
                                    reservation.status === "confirmed" && (
                                        <small className="dayuse-cancel-expired">
                                            キャンセル期限を過ぎています。料金が発生します。
                                        </small>
                                    )}
                            </article>
                        ))}
                    </div>
                ) : (
                    <p className="dayuse-account-intro">
                        時間貸しの予約履歴はまだありません。
                    </p>
                )}
            </section>

            <section className="dayuse-account-card">
                <div className="dayuse-account-title-row">
                    <h2>会員情報</h2>
                    <button
                        type="button"
                        className="dayuse-text-button"
                        onClick={() => setEditOpen((current) => !current)}
                    >
                        {editOpen ? "閉じる" : "変更する"}
                    </button>
                </div>
                {!editOpen ? (
                    <dl className="dayuse-profile-list">
                        <div>
                            <dt>ニックネーム</dt>
                            <dd>{user.nickname}</dd>
                        </div>
                        <div>
                            <dt>メールアドレス</dt>
                            <dd>{user.email}</dd>
                        </div>
                        <div>
                            <dt>電話番号</dt>
                            <dd>{user.phone || "未登録"}</dd>
                        </div>
                        <div>
                            <dt>居住地域</dt>
                            <dd>
                                {[user.prefecture, user.city]
                                    .filter(Boolean)
                                    .join(" ") || "未登録"}
                            </dd>
                        </div>
                    </dl>
                ) : (
                    <form onSubmit={saveProfile} noValidate>
                        {Object.keys(errors).some(
                            (key) =>
                                ![
                                    "currentPassword",
                                    "newPassword",
                                    "newPassword_confirmation",
                                ].includes(key),
                        ) && (
                            <div className="dayuse-account-error">
                                入力内容をご確認のうえ、もう一度お試しください。
                            </div>
                        )}
                        <div className="dayuse-form-grid">
                            <label className="dayuse-form-label">
                                <span>
                                    電話番号 <DayUseRequired />
                                </span>
                                <input
                                    value={form.phone}
                                    onChange={(event) =>
                                        updateField(
                                            "phone",
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={!!errors.phone}
                                />
                                <DayUseFieldError error={errors.phone} />
                            </label>
                            <label className="dayuse-form-label">
                                都道府県
                                <select
                                    value={form.prefecture}
                                    onChange={(event) => {
                                        updateField(
                                            "prefecture",
                                            event.target.value,
                                        );
                                        updateField("city", "");
                                    }}
                                >
                                    <option value="">選択してください</option>
                                    {PREFECTURES.map((prefecture) => (
                                        <option
                                            key={prefecture}
                                            value={prefecture}
                                        >
                                            {prefecture}
                                        </option>
                                    ))}
                                </select>
                                <DayUseFieldError
                                    error={errors.prefecture}
                                />
                            </label>
                            <label className="dayuse-form-label">
                                市区町村
                                <select
                                    value={form.city}
                                    onChange={(event) =>
                                        updateField("city", event.target.value)
                                    }
                                    disabled={!form.prefecture}
                                >
                                    <option value="">選択してください</option>
                                    {getCities(form.prefecture).map((city) => (
                                        <option key={city} value={city}>
                                            {city}
                                        </option>
                                    ))}
                                </select>
                                <DayUseFieldError error={errors.city} />
                            </label>
                            <label className="dayuse-form-label">
                                生年月日
                                <BirthDatePicker
                                    value={form.birthDate}
                                    onChange={(value) =>
                                        updateField("birthDate", value)
                                    }
                                    style={dayUsePickerStyle}
                                />
                                <DayUseFieldError error={errors.birthDate} />
                            </label>
                            <label className="dayuse-form-label">
                                利用形態
                                <select
                                    value={form.hasFamily}
                                    onChange={(event) =>
                                        updateField(
                                            "hasFamily",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="individual">個人</option>
                                    <option value="friends">友人</option>
                                    <option value="couple">カップル</option>
                                    <option value="married">ご夫婦</option>
                                    <option value="family">
                                        ご家族（お子さんあり）
                                    </option>
                                </select>
                                <DayUseFieldError
                                    error={errors.hasFamily}
                                />
                            </label>
                            {form.hasFamily === "family" && (
                                <div className="dayuse-form-label dayuse-form-wide">
                                    ご家族の方の生まれ年
                                    <small>
                                        お名前や生年月日は不要です。生まれ年だけご登録ください。
                                    </small>
                                    <div className="dayuse-family-years">
                                        {form.familyBirthYears.map(
                                            (birthYear, index) => (
                                                <div key={index}>
                                                    <select
                                                        value={birthYear}
                                                        onChange={(event) =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    familyBirthYears:
                                                                        current.familyBirthYears.map(
                                                                            (
                                                                                year,
                                                                                yearIndex,
                                                                            ) =>
                                                                                yearIndex ===
                                                                                index
                                                                                    ? event
                                                                                          .target
                                                                                          .value
                                                                                    : year,
                                                                        ),
                                                                }),
                                                            )
                                                        }
                                                        aria-label={`ご家族${index + 1}人目の生まれ年`}
                                                    >
                                                        <option value="">
                                                            生まれ年を選択
                                                        </option>
                                                        {FAMILY_BIRTH_YEAR_OPTIONS.map(
                                                            (year) => (
                                                                <option
                                                                    key={year}
                                                                    value={year}
                                                                >
                                                                    {year}年
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <span>
                                                        {getApproximateAge(
                                                            birthYear,
                                                        )}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setForm(
                                                                (current) => ({
                                                                    ...current,
                                                                    familyBirthYears:
                                                                        current.familyBirthYears.filter(
                                                                            (
                                                                                _,
                                                                                yearIndex,
                                                                            ) =>
                                                                                yearIndex !==
                                                                                index,
                                                                        ),
                                                                }),
                                                            )
                                                        }
                                                        aria-label={`ご家族${index + 1}人目を削除`}
                                                    >
                                                        <FaTrashAlt
                                                            size={12}
                                                        />
                                                    </button>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        className="dayuse-family-add"
                                        onClick={() =>
                                            setForm((current) => ({
                                                ...current,
                                                familyBirthYears: [
                                                    ...current.familyBirthYears,
                                                    "",
                                                ],
                                            }))
                                        }
                                    >
                                        <FaPlus size={11} /> ご家族を追加
                                    </button>
                                    <DayUseFieldError
                                        error={firstArrayError(
                                            errors,
                                            "familyBirthYears",
                                        )}
                                    />
                                </div>
                            )}
                            <label className="dayuse-form-label">
                                知ったきっかけ
                                <select
                                    value={form.howFound}
                                    onChange={(event) =>
                                        updateField(
                                            "howFound",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">選択してください</option>
                                    <option value="search">検索エンジン</option>
                                    <option value="sns">SNS</option>
                                    <option value="friend">知人の紹介</option>
                                    <option value="media">雑誌・テレビ</option>
                                    <option value="other">その他</option>
                                </select>
                                <DayUseFieldError error={errors.howFound} />
                            </label>
                            <label className="dayuse-form-label dayuse-form-wide">
                                利用時の懸念
                                <textarea
                                    value={form.concerns}
                                    onChange={(event) =>
                                        updateField(
                                            "concerns",
                                            event.target.value,
                                        )
                                    }
                                />
                                <DayUseFieldError error={errors.concerns} />
                            </label>
                            <label className="dayuse-form-label dayuse-form-wide">
                                期待すること
                                <textarea
                                    value={form.expectations}
                                    onChange={(event) =>
                                        updateField(
                                            "expectations",
                                            event.target.value,
                                        )
                                    }
                                />
                                <DayUseFieldError
                                    error={errors.expectations}
                                />
                            </label>
                        </div>
                        <button
                            type="submit"
                            className="dayuse-button dayuse-button-primary"
                        >
                            会員情報を保存
                        </button>
                    </form>
                )}
            </section>

            <section className="dayuse-account-card">
                <h2>パスワードの変更</h2>
                {passwordError && (
                    <p className="dayuse-account-error">{passwordError}</p>
                )}
                <form
                    onSubmit={savePassword}
                    className="dayuse-form-grid"
                    noValidate
                >
                    <label className="dayuse-form-label">
                        <span>
                            現在のパスワード <DayUseRequired />
                        </span>
                        <input
                            type="password"
                            value={passwords.current}
                            onChange={(event) =>
                                setPasswords((current) => ({
                                    ...current,
                                    current: event.target.value,
                                }))
                            }
                            required
                            aria-invalid={!!errors.currentPassword}
                        />
                        <DayUseFieldError error={errors.currentPassword} />
                    </label>
                    <label className="dayuse-form-label">
                        <span>
                            新しいパスワード <DayUseRequired />
                        </span>
                        <input
                            type="password"
                            value={passwords.next}
                            onChange={(event) =>
                                setPasswords((current) => ({
                                    ...current,
                                    next: event.target.value,
                                }))
                            }
                            required
                            aria-invalid={!!errors.newPassword}
                        />
                        <DayUseFieldError error={errors.newPassword} />
                    </label>
                    <label className="dayuse-form-label dayuse-form-wide">
                        <span>
                            新しいパスワード（確認） <DayUseRequired />
                        </span>
                        <input
                            type="password"
                            value={passwords.confirmation}
                            onChange={(event) =>
                                setPasswords((current) => ({
                                    ...current,
                                    confirmation: event.target.value,
                                }))
                            }
                            required
                            aria-invalid={!!errors.newPassword_confirmation}
                        />
                        <DayUseFieldError
                            error={errors.newPassword_confirmation}
                        />
                    </label>
                    <button
                        type="submit"
                        className="dayuse-button dayuse-button-primary dayuse-form-wide"
                    >
                        パスワードを変更
                    </button>
                </form>
            </section>

            <button
                type="button"
                className="dayuse-button dayuse-button-outline"
                onClick={logout}
            >
                ログアウト
            </button>

            <section className="dayuse-account-card dayuse-withdraw-card">
                <h2>会員退会</h2>
                <p className="dayuse-account-intro">
                    {showDeleteConfirm
                        ? "時間貸しから退会すると、同じ会員情報を利用する宿泊サイトも退会扱いとなり、宿泊・時間貸しの双方へログインできなくなります。この操作を実行しますか？"
                        : "退会すると、宿泊サイトと時間貸しサイトの双方が利用できなくなります。"}
                </p>
                <div className="dayuse-withdraw-actions">
                    {showDeleteConfirm ? (
                        <>
                            <button
                                type="button"
                                className="dayuse-button dayuse-button-outline"
                                onClick={() => setShowDeleteConfirm(false)}
                            >
                                キャンセル
                            </button>
                            <button
                                type="button"
                                className="dayuse-button dayuse-button-danger"
                                onClick={deleteAccount}
                            >
                                退会を確定する
                            </button>
                        </>
                    ) : (
                        <button
                            type="button"
                            className="dayuse-button dayuse-button-danger"
                            onClick={() => setShowDeleteConfirm(true)}
                        >
                            退会手続きへ
                        </button>
                    )}
                </div>
            </section>
        </DayUseAccountShell>
    );
}

function DayUseFieldError({ error }: { error?: string }) {
    if (!error) {
        return null;
    }

    return <small className="dayuse-field-error">{error}</small>;
}

function firstArrayError(
    errors: Record<string, string>,
    prefix: string,
): string | undefined {
    return Object.entries(errors).find(([key]) =>
        key.startsWith(`${prefix}.`),
    )?.[1];
}
