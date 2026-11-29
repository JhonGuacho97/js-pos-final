import React from 'react';
import {Helmet} from 'react-helmet';
import {useSelector} from "react-redux";

// Título de la pestaña: "<página> | <negocio>". Mientras no llega el nombre
// del negocio se muestra solo la página (nunca "| undefined").
const TabTitle = (props) => {
    const { title } = props;
    const frontSetting = useSelector(state => state.frontSetting);
    const companyName = frontSetting?.value?.company_name;
    const logo = frontSetting?.value?.logo;

    return (
        <Helmet>
            <title>{companyName ? `${title} | ${companyName}` : `${title}`}</title>
            {logo && <link rel="icon" type="image/png" href={logo} sizes="16x16" />}
        </Helmet>
    )
}

export default TabTitle;
