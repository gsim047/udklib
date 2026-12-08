#!/bin/bash

sudo curl -o /usr/local/share/ca-certificates/russian_trusted_root_ca.crt "https://gu-st.ru/content/lending/russian_trusted_root_ca_pem.crt"
sudo curl -o /usr/local/share/ca-certificates/russian_trusted_sub_ca.crt "https://gu-st.ru/content/lending/russian_trusted_sub_ca_pem.crt"

sudo update-ca-certificates
