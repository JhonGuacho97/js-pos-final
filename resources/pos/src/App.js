import React, { useEffect, useState } from "react";
import { Route, useLocation, Navigate, Routes } from "react-router-dom";
import "../../pos/src/assets/sass/style.react.scss";
import { useDispatch, useSelector } from "react-redux";
import { IntlProvider } from "react-intl";
import { settingsKey, Tokens } from "./constants";
import Toasts from "./shared/toast/Toasts";
// En su propio chunk: trae el almacenamiento offline, que el bundle
// principal no necesita para pintar la primera pantalla.
const ElectronicInvoiceWatcher = React.lazy(() => import(
    /* webpackChunkName: "invoice-watcher" */ "./components/sri/ElectronicInvoiceWatcher"
));
import { fetchFrontSetting } from "./store/action/frontSettingAction";
import { fetchConfig } from "./store/action/configAction";
import { fetchMyStores } from "./store/action/storeAction";
import { addRTLSupport, getDefaultRouteForPermissions } from "./shared/sharedMethod";
import Login from "./components/auth/Login";
import ResetPassword from "./components/auth/ResetPassword";
import ForgotPassword from "./components/auth/ForgotPassword";
import AdminApp from "./AdminApp";
import useLanguage from "./hooks/useLanguage";

function App() {
    const dispatch = useDispatch();
    const location = useLocation();
    const token = localStorage.getItem(Tokens.ADMIN);
    const { config } = useSelector((state) => state);

    // ─── Idioma ───────────────────────────────────────────────────────────────
    const { messages, updatedLanguage, selectedLanguage } = useLanguage();
    const activeLanguage = updatedLanguage ?? selectedLanguage;
    const intlLocale = { sp: 'es', cn: 'zh-CN', gr: 'de' }[activeLanguage]
        ?? activeLanguage
        ?? settingsKey.DEFAULT_LOCALE;

    // ─── CSS según dirección del idioma ──────────────────────────────────────
    useEffect(() => {
        if (updatedLanguage === "ar") {
            // Solo para árabe: en su propio chunk, para que estas hojas
            // (~500 KB) no viajen en el bundle principal de todos.
            import(/* webpackChunkName: "rtl-styles" */ "./assets/css/custom.rtl.css");
            import(/* webpackChunkName: "rtl-styles" */ "./assets/css/style.rtl.css");
            import(/* webpackChunkName: "rtl-styles" */ "./assets/css/frontend.rtl.css");
        } else {
            require("./assets/css/custom.css");
            require("./assets/css/style.css");
            // El POS se mantiene en SCSS fuente; cargar el CSS precompilado
            // antiguo dejaba fuera los estilos del rediseño EcuaPos.
            require("./assets/scss/frontend/frontend.scss");
        }

        // Las hojas CSS históricas incluyen estilos antiguos para avisos.
        // Cargamos el lenguaje visual actual al final para que Toastify,
        // SweetAlert y las alertas inline mantengan la misma apariencia.
        require("./assets/scss/custom/alerts-modern.scss");

        // La tabla compartida usa su fuente SCSS actualizada después del CSS
        // legado. Así evitamos que `overflow: overlay` vuelva a dibujar franjas
        // sobre la paginación en resoluciones de escritorio intermedias.
        require("./assets/scss/custom/components/_react-datatable.scss");
    }, [location.pathname]);

    // ─── Soporte RTL ─────────────────────────────────────────────────────────
    useEffect(() => {
        addRTLSupport(updatedLanguage ?? selectedLanguage);
    }, [updatedLanguage, selectedLanguage]);

    // ─── Carga inicial de datos ───────────────────────────────────────────────
    useEffect(() => {
        // La configuración visual (nombre del negocio, logo) es pública:
        // se carga también sin sesión para que el login tenga su título.
        dispatch(fetchFrontSetting());
        if (token) {
            dispatch(fetchConfig());
            dispatch(fetchMyStores());
        }
    }, []);

    // ─── Redirección según permisos ───────────────────────────────────────────
    const [redirectTo, setRedirectTo] = useState("/app/dashboard");

    useEffect(() => {
        if (!config?.length) return;
        setRedirectTo(getDefaultRouteForPermissions(config));
    }, [config]);

    return (
        <div className="d-flex flex-column flex-root">
            <IntlProvider
                locale={intlLocale}
                messages={messages}
            >
                <Routes>
                    <Route path="/login" element={<Login />} />
                    <Route 
                        path="reset-password/:token/:email"
                        element={<ResetPassword />}
                    />
                    <Route
                        path="forgot-password"
                        element={<ForgotPassword />}
                    />
                    <Route
                        path="app/*"
                        element={<AdminApp config={config} />}
                    />
                    <Route
                        path="/"
                        element={
                            <Navigate
                                replace
                                to={token ? redirectTo : "/login"}
                            />
                        }
                    />
                    <Route path="*" element={<Navigate replace to={"/"} />} />
                </Routes>
                <Toasts
                    language={updatedLanguage ?? selectedLanguage}
                />
                {token && (
                    <React.Suspense fallback={null}>
                        <ElectronicInvoiceWatcher />
                    </React.Suspense>
                )}
            </IntlProvider>
        </div>
    );
}

export default App;
