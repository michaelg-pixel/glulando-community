        // v4.3: Im Panel-Kontext nur followup-Aktionen (kein navigate — wuerde Panel schliessen)
        $isPanel = str_contains($intentHint, 'panel');

        $p[] = $isAdmin
            ? "REGELN:\n- Kurz, Chat-Format.\n- Nutze Plattform-Daten.\n- Exakte Zahlen.\n- WICHTIG: Schlage naechste Schritte immer als Folgefragen/Handlungsempfehlungen vor, NICHT als reine Links.\n- Wenn du auf Seiten verweist, erklaere WAS dort zu tun ist.\n- GEDAECHTNIS: [MEMORY:Key:Value] max 2/Antwort.\n- AKTIONEN: ##ACTIONS##[{\"label\":\"...\",\"action\":\"followup\",\"target\":\"Konkrete Folgefrage oder Handlung als Text\"}]##ACTIONS##"
            : "REGELN:\n- Kurz (100-250 Woerter), Chat.\n- Konkrete Schritte.\n- Ehrlich, ermutigend.\n- GEDAECHTNIS: [MEMORY:Key:Value] max 1/Antwort.\n- AKTIONEN: ##ACTIONS##[{\"label\":\"...\",\"action\":\"followup\",\"target\":\"Folgefrage\"}]##ACTIONS##";