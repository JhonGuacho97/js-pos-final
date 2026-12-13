import { setLoading } from "./loadingAction";
import { downloadPdf } from "./downloadReportAction";
import { apiBaseURL, bestCustomerActionType, toastType } from "../../constants";
import apiConfig from "../../config/apiConfig";
import { setTotalRecord } from "./totalRecordAction";
import requestParam from "../../shared/requestParam";
import { addToast } from "./toastAction";

export const bestCustomerReportAction =
    (filter = {}, isLoading = true) =>
    async (dispatch) => {
        if (isLoading) {
            dispatch(setLoading(true));
        }
        let url = apiBaseURL.BEST_CUSTOMERS_REPORT;
        if (
            !_.isEmpty(filter) &&
            (filter.page ||
                filter.pageSize ||
                filter.search ||
                filter.order_By ||
                filter.created_at)
        ) {
            url += requestParam(filter, null, null, null, url);
        }
        apiConfig
            .get(url)
            .then((response) => {
                if (isLoading) {
                    dispatch(setLoading(false));
                }
                dispatch({
                    type: bestCustomerActionType.FETCH_BEST_CUSTOMER_REPORT,
                    payload: response.data,
                });
                dispatch(
                    setTotalRecord(
                        response.data.meta.total !== undefined &&
                            response.data.meta.total >= 0
                            ? response.data.meta.total
                            : response.data.data.total
                    )
                );
            })
            .catch(({ response }) => {
                // Sin respuesta = la petición se canceló al salir de la página.
                if (!response) return;
                dispatch(
                    addToast({
                        text: response.data?.message || "No se pudo cargar el informe",
                        type: toastType.ERROR,
                    })
                );
            });
    };

export const bestCustomerPdfAction =
    (isLoading = true) =>
    (dispatch) =>
        dispatch(downloadPdf(apiBaseURL.BEST_CUSTOMERS_REPORT_PDF, null, isLoading));

