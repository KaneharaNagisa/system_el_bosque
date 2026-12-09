import { router, usePage } from "@inertiajs/react";
import { createContext, useContext, useEffect, type ReactNode } from "react";

export interface UserProfile {
    nickname: string;
    email: string;
    phone: string;
    password: string;
    birthDate: string;
    prefecture: string;
    city: string;
    hasPet: string;
    petBreed: string;
    petBreed2?: string;
    hasFamily: string;
    familyBirthYears: string[];
    concerns: string;
    howFound: string;
    expectations: string;
}

type RegistrationProfile = UserProfile & {
    privacyAccepted?: boolean;
};

interface AuthContextType {
    user: UserProfile | null;
    isLoggedIn: boolean;
    login: (
        email: string,
        password: string,
        redirect: string,
        onError: (message: string) => void,
    ) => void;
    logout: () => void;
    sendRegistrationEmail: (
        email: string,
        onSuccess: () => void,
        onError: (message: string) => void,
        redirect?: string,
    ) => void;
    register: (
        profile: RegistrationProfile,
        redirect: string,
        onSuccess: () => void,
        onError: (message: string) => void,
    ) => void;
    updateProfile: (
        updates: Partial<UserProfile>,
        onSuccess?: () => void,
    ) => void;
    changePassword: (
        currentPassword: string,
        newPassword: string,
        onSuccess: () => void,
        onError: () => void,
    ) => void;
    deleteAccount: () => void;
    pendingEmail: string;
    setPendingEmail: (email: string) => void;
}

const defaultAuthContext: AuthContextType = {
    user: null,
    isLoggedIn: false,
    login: () => {},
    logout: () => {},
    sendRegistrationEmail: () => {},
    register: () => {},
    updateProfile: () => {},
    changePassword: () => {},
    deleteAccount: () => {},
    pendingEmail: "",
    setPendingEmail: () => {},
};

const AuthContext = createContext<AuthContextType>(defaultAuthContext);

export function AuthProvider({ children }: { children: ReactNode }) {
    useEffect(() => {
        Object.keys(sessionStorage)
            .filter((key) => key.startsWith("elbosque_navigation_state:"))
            .forEach((key) => sessionStorage.removeItem(key));
    }, []);

    const { auth, page } = usePage<{
        auth?: { user: UserProfile | null };
        page?: string;
    }>().props;
    const isDayUse = page?.startsWith("dayuse") ?? false;
    const login: AuthContextType["login"] = (
        email,
        password,
        redirect,
        onError,
    ) => {
        router.post(
            isDayUse ? "/dayuse/login" : "/login",
            { email, password, redirect },
            {
                onError: (errors) =>
                    onError(
                        String(errors.email ?? "ログインできませんでした。"),
                    ),
            },
        );
    };
    const logout = () =>
        router.post(isDayUse ? "/dayuse/logout" : "/logout");
    const sendRegistrationEmail: AuthContextType["sendRegistrationEmail"] = (
        email,
        onSuccess,
        onError,
        redirect,
    ) => {
        router.post(
            isDayUse ? "/dayuse/register/email" : "/register/email",
            { email, redirect },
            {
                preserveScroll: true,
                onSuccess,
                onError: (errors) =>
                    onError(
                        String(
                            errors.email ??
                                "確認メールを送信できませんでした。",
                        ),
                    ),
            },
        );
    };
    const register: AuthContextType["register"] = (
        profile,
        redirect,
        onSuccess,
        onError,
    ) => {
        router.post(
            isDayUse ? "/dayuse/register" : "/register",
            {
                ...profile,
                password_confirmation: profile.password,
                redirect,
            },
            {
                onSuccess,
                onError: (errors) =>
                    onError(
                        String(
                            Object.values(errors)[0] ??
                                "会員登録に失敗しました。",
                        ),
                    ),
            },
        );
    };
    const updateProfile: AuthContextType["updateProfile"] = (
        updates,
        onSuccess,
    ) => {
        router.patch(isDayUse ? "/dayuse/mypage" : "/mypage", updates, {
            preserveScroll: true,
            onSuccess,
        });
    };
    const changePassword: AuthContextType["changePassword"] = (
        currentPassword,
        newPassword,
        onSuccess,
        onError,
    ) => {
        router.patch(
            isDayUse ? "/dayuse/mypage/password" : "/mypage/password",
            {
                currentPassword,
                newPassword,
                newPassword_confirmation: newPassword,
            },
            { preserveScroll: true, onSuccess, onError },
        );
    };
    const deleteAccount = () =>
        router.delete(isDayUse ? "/dayuse/mypage" : "/mypage");

    return (
        <AuthContext.Provider
            value={{
                user: auth?.user ?? null,
                isLoggedIn: !!auth?.user,
                login,
                logout,
                sendRegistrationEmail,
                register,
                updateProfile,
                changePassword,
                deleteAccount,
                pendingEmail: "",
                setPendingEmail: () => {},
            }}
        >
            {children}
        </AuthContext.Provider>
    );
}

export function useAuth() {
    return useContext(AuthContext);
}
