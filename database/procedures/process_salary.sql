CREATE OR REPLACE PROCEDURE STLBAS.process_salary (
   p_user IN VARCHAR2,
   p_dry_run IN VARCHAR2 DEFAULT 'N'
)
AS
   v_glcode         NUMBER;
   v_glcode1        NUMBER;
   v_remarks_null   NUMBER := 0;
   v_debit1         NUMBER := 0;
   v_credit1        NUMBER := 0;
   v_debit2         NUMBER := 0;
   v_credit2        NUMBER := 0;
   v_debit3         NUMBER := 0;
   v_credit3        NUMBER := 0;
   v_missing_actype NUMBER := 0;
   v_oprstamp       VARCHAR2 (50) := NVL (p_user, 'SYSADM');
BEGIN
   BEGIN
      SELECT COUNT (1)
        INTO v_remarks_null
        FROM stlbas.emp_sal_trans e
       WHERE (REMARKS IS NULL OR DEBCRE NOT IN ('D', 'B', 'C'));
   EXCEPTION
      WHEN OTHERS
      THEN
         v_remarks_null := 0;
   END;

   IF v_remarks_null > 0
   THEN
      raise_application_error (
         -20009,
         'Remarks can''t be Null or DEBCRE value should be D, C, B only!');
      GOTO exit_level;
   END IF;

   BEGIN
      SELECT SUM (NVL (debit, 0)) debit, SUM (NVL (credit, 0)) credit
        INTO v_debit1, v_credit1
        FROM (  SELECT DECODE (DEBCRE, 'D', SUM (NVL (DEBITAMT, 0))) debit,
                       DECODE (DEBCRE, 'B', SUM (NVL (CREDITAMT, 0))) credit
                  FROM stlbas.emp_sal_trans e
                 WHERE DEBCRE IN ('D', 'B')
              GROUP BY DEBCRE);
   EXCEPTION
      WHEN OTHERS
      THEN
         v_debit1 := 0;
         v_credit1 := 0;
   END;

   BEGIN
      SELECT SUM (NVL (debit, 0)) debit, SUM (NVL (credit, 0)) credit
        INTO v_debit2, v_credit2
        FROM (  SELECT DECODE (DEBCRE, 'B', SUM (NVL (DEBITAMT, 0))) debit,
                       DECODE (DEBCRE, 'C', SUM (NVL (CREDITAMT, 0))) credit
                  FROM stlbas.emp_sal_trans e
                 WHERE DEBCRE IN ('C', 'B')
              GROUP BY DEBCRE);
   EXCEPTION
      WHEN OTHERS
      THEN
         v_debit2 := 0;
         v_credit2 := 0;
   END;

   IF NOT (ROUND (v_debit1, 2) = ROUND (v_credit1, 2)
           AND ROUND (v_debit2, 2) = ROUND (v_credit2, 2))
   THEN
      raise_application_error (
         -20009,
         'Debit-Credit sum should be same at EMP_SAL_TRANS table, Please check!');
      GOTO exit_level;
   END IF;

   BEGIN
      SELECT COUNT (1)
        INTO v_missing_actype
        FROM stlbas.emp_sal_trans e
       WHERE e.debcre IN ('D', 'B', 'C')
         AND NOT EXISTS
                (SELECT 1
                   FROM stlbas.stfacmas m
                  WHERE     m.brancd = SUBSTR (e.ActNum, 1, 3)
                        AND m.actnum = e.ActNum
                        AND m.acstat NOT IN ('CLS', 'TRF')
                        AND m.actype IS NOT NULL);
   EXCEPTION
      WHEN OTHERS
      THEN
         v_missing_actype := 0;
   END;

   IF v_missing_actype > 0
   THEN
      raise_application_error (
         -20010,
         'Cannot insert NULL ACTYPE into STFETRAND. Some ACTNUM rows are missing active account master setup in STFACMAS.');
      GOTO exit_level;
   END IF;

   BEGIN
      INSERT INTO stfetrand (BRANCD,
                             DOCTYP,
                             DOCNUM,
                             SERNUM,
                             DOCDAT,
                             VALDAT,
                             OPRCOD,
                             ACTYPE,
                             ACTNUM,
                             CURCDE,
                             EXRATE,
                             DEBCRE,
                             DBAMFC,
                             DBAMLC,
                             CRAMFC,
                             CRAMLC,
                             BALFLG,
                             CHGFLG,
                             CHQSER,
                             CHQNUM,
                             CHQDAT,
                             prtflg,
                             glcode,
                             opbrancd,
                             remark,
                             modcde,
                             supid2,
                             drcode,
                             crcode,
                             oprstamp,
                             timstamp,
                             glflag,
                             refno5,
                             authflag)
         SELECT SUBSTR (ActNum, 1, 3) brancd,
                'DC',
                '007DC999995',
                1,
                TRUNC (SYSDATE),
                TRUNC (SYSDATE),
                'WDL',
                (SELECT actype
                   FROM stlbas.stfacmas
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actnum = e.ActNum
                        AND acstat NOT IN ('CLS', 'TRF'))
                   actype,
                ACTNUM,
                'BDT',
                1,
                'D',
                debitamt,
                debitamt,
                0,
                0,
                'Y' BALFLG,
                'N' CHGFLG,
                Chqser,
                Chqnum,
                Chqdat,
                'N' prtflg,
                '' glcode,
                '007' opbrancd,
                Remarks remark,
                'ST' modcde,
                '' supid2,
                (SELECT glcode
                   FROM stlbas.stfaccur a
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actype =
                               (SELECT actype
                                  FROM stlbas.stfacmas
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actnum = e.ActNum
                                       AND acstat NOT IN ('CLS', 'TRF'))
                        AND typcde = 'GEN'
                        AND curcde = 'BDT'
                        AND effdat =
                               (SELECT MAX (effdat)
                                  FROM stlbas.stfaccur b
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actype = a.actype
                                       AND typcde = 'GEN'
                                       AND curcde = a.curcde
                                       AND effdat <= TRUNC (SYSDATE)))
                   drcode,
                'DUMMY' crcode,
                v_oprstamp oprstamp,
                SYSDATE timstamp,
                'Y' glflag,
                'SCRIPT_XLS' refno5,
                '' authflag
           FROM stlbas.emp_sal_trans e
          WHERE debcre = 'D';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20001, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   BEGIN
      INSERT INTO stfetrand (BRANCD,
                             DOCTYP,
                             DOCNUM,
                             SERNUM,
                             DOCDAT,
                             VALDAT,
                             OPRCOD,
                             ACTYPE,
                             ACTNUM,
                             CURCDE,
                             EXRATE,
                             DEBCRE,
                             DBAMFC,
                             DBAMLC,
                             CRAMFC,
                             CRAMLC,
                             BALFLG,
                             CHGFLG,
                             CHQSER,
                             CHQNUM,
                             CHQDAT,
                             prtflg,
                             glcode,
                             opbrancd,
                             remark,
                             modcde,
                             supid2,
                             drcode,
                             crcode,
                             oprstamp,
                             timstamp,
                             glflag,
                             refno5,
                             authflag)
         SELECT SUBSTR (ActNum, 1, 3) brancd,
                'DC',
                '007DC999995',
                ROWNUM + 1 sernum,
                TRUNC (SYSDATE),
                TRUNC (SYSDATE),
                'DEP',
                (SELECT actype
                   FROM stlbas.stfacmas
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actnum = e.ActNum
                        AND acstat NOT IN ('CLS', 'TRF'))
                   actype,
                ACTNUM,
                'BDT',
                1,
                'C',
                0,
                0,
                CREDITAMT,
                CREDITAMT,
                'Y' BALFLG,
                'N' CHGFLG,
                Chqser,
                Chqnum,
                Chqdat,
                'N' prtflg,
                '' glcode,
                '007' opbrancd,
                Remarks remark,
                'ST' modcde,
                '' supid2,
                'DUMMY' drcode,
                (SELECT glcode
                   FROM stlbas.stfaccur a
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actype =
                               (SELECT actype
                                  FROM stlbas.stfacmas
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actnum = e.ActNum
                                       AND acstat NOT IN ('CLS', 'TRF'))
                        AND typcde = 'GEN'
                        AND curcde = 'BDT'
                        AND effdat =
                               (SELECT MAX (effdat)
                                  FROM stlbas.stfaccur b
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actype = a.actype
                                       AND typcde = 'GEN'
                                       AND curcde = a.curcde
                                       AND effdat <= TRUNC (SYSDATE)))
                   crcode,
                v_oprstamp oprstamp,
                SYSDATE timstamp,
                'Y' glflag,
                'SCRIPT_XLS' refno5,
                '' authflag
           FROM stlbas.emp_sal_trans e
          WHERE SUBSTR (ActNum, 1, 3) = '007' AND debcre = 'B';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20002, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   BEGIN
      INSERT INTO stfetrand (BRANCD,
                             DOCTYP,
                             DOCNUM,
                             SERNUM,
                             DOCDAT,
                             VALDAT,
                             OPRCOD,
                             ACTYPE,
                             ACTNUM,
                             CURCDE,
                             EXRATE,
                             DEBCRE,
                             DBAMFC,
                             DBAMLC,
                             CRAMFC,
                             CRAMLC,
                             BALFLG,
                             CHGFLG,
                             CHQSER,
                             CHQNUM,
                             CHQDAT,
                             prtflg,
                             glcode,
                             opbrancd,
                             remark,
                             modcde,
                             supid2,
                             drcode,
                             crcode,
                             oprstamp,
                             timstamp,
                             glflag,
                             refno5,
                             authflag)
         SELECT SUBSTR (ActNum, 1, 3) brancd,
                'IT',
                '007IT999995',
                ROWNUM sernum,
                TRUNC (SYSDATE),
                TRUNC (SYSDATE),
                'DEP',
                (SELECT actype
                   FROM stlbas.stfacmas
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actnum = e.ActNum
                        AND acstat NOT IN ('CLS', 'TRF'))
                   actype,
                ACTNUM,
                'BDT',
                1,
                'C',
                0,
                0,
                CREDITAMT,
                CREDITAMT,
                'Y' BALFLG,
                'N' CHGFLG,
                Chqser,
                Chqnum,
                Chqdat,
                'N' prtflg,
                '' glcode,
                '007' opbrancd,
                Remarks remark,
                'ST' modcde,
                '' supid2,
                '14100-07' drcode,
                (SELECT glcode
                   FROM stlbas.stfaccur a
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actype =
                               (SELECT actype
                                  FROM stlbas.stfacmas
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actnum = e.ActNum
                                       AND acstat NOT IN ('CLS', 'TRF'))
                        AND typcde = 'GEN'
                        AND curcde = 'BDT'
                        AND effdat =
                               (SELECT MAX (effdat)
                                  FROM stlbas.stfaccur b
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actype = a.actype
                                       AND typcde = 'GEN'
                                       AND curcde = a.curcde
                                       AND effdat <= TRUNC (SYSDATE)))
                   crcode,
                v_oprstamp oprstamp,
                SYSDATE timstamp,
                'Y' glflag,
                'SCRIPT_XLS' refno5,
                '' authflag
           FROM stlbas.emp_sal_trans e
          WHERE SUBSTR (ActNum, 1, 3) <> '007' AND debcre = 'B';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20003, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   v_glcode := 997999;

   BEGIN
      FOR i IN (SELECT DOCNUM,
                       SERNUM,
                       ACTNUM,
                       DBAMFC,
                       DBAMLC,
                       CRAMFC,
                       CRAMLC,
                       remark
                  FROM stfetrand
                 WHERE doctyp = 'IT'
                   AND docnum = '007IT999995'
                   AND docdat = TRUNC (SYSDATE))
      LOOP
         INSERT INTO STLBAS.STTRNDTLD (COMPCODE,
                                       DOCTTYPE,
                                       SUBTTYPE,
                                       DOCNUMBR,
                                       DOCTDATE,
                                       SERLNUMB,
                                       ACCTCODE,
                                       NARATION,
                                       DBCRCODE,
                                       CURRCODE,
                                       EXCGRATE,
                                       JVFCAMNT,
                                       JVLCAMNT,
                                       REFDOCTY,
                                       REFDOCNO,
                                       REFSRLNO,
                                       REFDOCDT,
                                       OPRSTAMP,
                                       TIMSTAMP,
                                       AUTHFLAG)
              VALUES (
                        '007',
                        'GL',
                        1,
                        'GL' || v_glcode,
                        TRUNC (SYSDATE),
                        1,
                        (SELECT glcode
                           FROM stlbas.stbaninf
                          WHERE GRPCDE = '001' AND brancd = SUBSTR (i.ActNum, 1, 3)),
                        i.remark,
                        'C',
                        'BDT',
                        1,
                        i.CRAMFC,
                        i.CRAMLC,
                        'IT',
                        i.docnum,
                        i.SERNUM,
                        TRUNC (SYSDATE),
                        v_oprstamp,
                        SYSDATE,
                        'N');

         v_glcode := v_glcode + 1;
      END LOOP;
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20004, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   BEGIN
      INSERT INTO stfetrand (BRANCD,
                             DOCTYP,
                             DOCNUM,
                             SERNUM,
                             DOCDAT,
                             VALDAT,
                             OPRCOD,
                             ACTYPE,
                             ACTNUM,
                             CURCDE,
                             EXRATE,
                             DEBCRE,
                             DBAMFC,
                             DBAMLC,
                             CRAMFC,
                             CRAMLC,
                             BALFLG,
                             CHGFLG,
                             CHQSER,
                             CHQNUM,
                             CHQDAT,
                             prtflg,
                             glcode,
                             opbrancd,
                             remark,
                             modcde,
                             supid2,
                             drcode,
                             crcode,
                             oprstamp,
                             timstamp,
                             glflag,
                             refno5,
                             authflag)
         SELECT SUBSTR (ActNum, 1, 3) brancd,
                'DC',
                '007DC999996',
                ROWNUM sernum,
                TRUNC (SYSDATE),
                TRUNC (SYSDATE),
                'WDL',
                (SELECT actype
                   FROM stlbas.stfacmas
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actnum = e.ActNum
                        AND acstat NOT IN ('CLS', 'TRF'))
                   actype,
                ACTNUM,
                'BDT',
                1,
                'D',
                debitamt,
                debitamt,
                0,
                0,
                'Y' BALFLG,
                'N' CHGFLG,
                Chqser,
                Chqnum,
                Chqdat,
                'N' prtflg,
                '' glcode,
                '007' opbrancd,
                Remarks remark,
                'ST' modcde,
                '' supid2,
                (SELECT glcode
                   FROM stlbas.stfaccur a
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actype =
                               (SELECT actype
                                  FROM stlbas.stfacmas
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actnum = e.ActNum
                                       AND acstat NOT IN ('CLS', 'TRF'))
                        AND typcde = 'GEN'
                        AND curcde = 'BDT'
                        AND effdat =
                               (SELECT MAX (effdat)
                                  FROM stlbas.stfaccur b
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actype = a.actype
                                       AND typcde = 'GEN'
                                       AND curcde = a.curcde
                                       AND effdat <= TRUNC (SYSDATE)))
                   drcode,
                'DUMMY' crcode,
                v_oprstamp oprstamp,
                SYSDATE timstamp,
                'Y' glflag,
                'SCRIPT_XLS' refno5,
                '' authflag
           FROM stlbas.emp_sal_trans e
          WHERE SUBSTR (ActNum, 1, 3) = '007' AND debcre = 'B';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20005, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   BEGIN
      INSERT INTO stfetrand (BRANCD,
                             DOCTYP,
                             DOCNUM,
                             SERNUM,
                             DOCDAT,
                             VALDAT,
                             OPRCOD,
                             ACTYPE,
                             ACTNUM,
                             CURCDE,
                             EXRATE,
                             DEBCRE,
                             DBAMFC,
                             DBAMLC,
                             CRAMFC,
                             CRAMLC,
                             BALFLG,
                             CHGFLG,
                             CHQSER,
                             CHQNUM,
                             CHQDAT,
                             prtflg,
                             glcode,
                             opbrancd,
                             remark,
                             modcde,
                             supid2,
                             drcode,
                             crcode,
                             oprstamp,
                             timstamp,
                             glflag,
                             refno5,
                             authflag)
         SELECT SUBSTR (ActNum, 1, 3) brancd,
                'IT',
                '007IT999996',
                ROWNUM sernum,
                TRUNC (SYSDATE),
                TRUNC (SYSDATE),
                'WDL',
                (SELECT actype
                   FROM stlbas.stfacmas
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actnum = e.ActNum
                        AND acstat NOT IN ('CLS', 'TRF'))
                   actype,
                ACTNUM,
                'BDT',
                1,
                'D',
                debitamt,
                debitamt,
                0,
                0,
                'Y' BALFLG,
                'N' CHGFLG,
                Chqser,
                Chqnum,
                Chqdat,
                'N' prtflg,
                '' glcode,
                '007' opbrancd,
                Remarks remark,
                'ST' modcde,
                '' supid2,
                (SELECT glcode
                   FROM stlbas.stfaccur a
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actype =
                               (SELECT actype
                                  FROM stlbas.stfacmas
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actnum = e.ActNum
                                       AND acstat NOT IN ('CLS', 'TRF'))
                        AND typcde = 'GEN'
                        AND curcde = 'BDT'
                        AND effdat =
                               (SELECT MAX (effdat)
                                  FROM stlbas.stfaccur b
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actype = a.actype
                                       AND typcde = 'GEN'
                                       AND curcde = a.curcde
                                       AND effdat <= TRUNC (SYSDATE)))
                   drcode,
                '14100-07' crcode,
                v_oprstamp oprstamp,
                SYSDATE timstamp,
                'Y' glflag,
                'SCRIPT_XLS' refno5,
                '' authflag
           FROM stlbas.emp_sal_trans e
          WHERE SUBSTR (ActNum, 1, 3) <> '007' AND debcre = 'B';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20006, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   v_glcode1 := 998999;

   BEGIN
      FOR i IN (SELECT DOCNUM,
                       SERNUM,
                       ACTNUM,
                       DBAMFC,
                       DBAMLC,
                       CRAMFC,
                       CRAMLC,
                       remark
                  FROM stfetrand
                 WHERE doctyp = 'IT'
                   AND docnum = '007IT999996'
                   AND docdat = TRUNC (SYSDATE))
      LOOP
         INSERT INTO STLBAS.STTRNDTLD (COMPCODE,
                                       DOCTTYPE,
                                       SUBTTYPE,
                                       DOCNUMBR,
                                       DOCTDATE,
                                       SERLNUMB,
                                       ACCTCODE,
                                       NARATION,
                                       DBCRCODE,
                                       CURRCODE,
                                       EXCGRATE,
                                       JVFCAMNT,
                                       JVLCAMNT,
                                       REFDOCTY,
                                       REFDOCNO,
                                       REFSRLNO,
                                       REFDOCDT,
                                       OPRSTAMP,
                                       TIMSTAMP,
                                       AUTHFLAG)
              VALUES (
                        '007',
                        'GL',
                        1,
                        'GL' || v_glcode1,
                        TRUNC (SYSDATE),
                        1,
                        (SELECT glcode
                           FROM stlbas.stbaninf
                          WHERE GRPCDE = '001' AND brancd = SUBSTR (i.ActNum, 1, 3)),
                        i.remark,
                        'D',
                        'BDT',
                        1,
                        i.DBAMFC,
                        i.DBAMLC,
                        'IT',
                        i.docnum,
                        i.SERNUM,
                        TRUNC (SYSDATE),
                        v_oprstamp,
                        SYSDATE,
                        'N');

         v_glcode1 := v_glcode1 + 1;
      END LOOP;
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20007, SQLERRM || v_glcode1);
         ROLLBACK;
         GOTO exit_level;
   END;

   BEGIN
      INSERT INTO stfetrand (BRANCD,
                             DOCTYP,
                             DOCNUM,
                             SERNUM,
                             DOCDAT,
                             VALDAT,
                             OPRCOD,
                             ACTYPE,
                             ACTNUM,
                             CURCDE,
                             EXRATE,
                             DEBCRE,
                             DBAMFC,
                             DBAMLC,
                             CRAMFC,
                             CRAMLC,
                             BALFLG,
                             CHGFLG,
                             CHQSER,
                             CHQNUM,
                             CHQDAT,
                             prtflg,
                             glcode,
                             opbrancd,
                             remark,
                             modcde,
                             supid2,
                             drcode,
                             crcode,
                             oprstamp,
                             timstamp,
                             glflag,
                             refno5,
                             authflag)
         SELECT SUBSTR (ActNum, 1, 3) brancd,
                'DC',
                '007DC999996',
                999,
                TRUNC (SYSDATE),
                TRUNC (SYSDATE),
                'DEP',
                (SELECT actype
                   FROM stlbas.stfacmas
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actnum = e.ActNum
                        AND acstat NOT IN ('CLS', 'TRF'))
                   actype,
                ACTNUM,
                'BDT',
                1,
                'C',
                0,
                0,
                CREDITAMT,
                CREDITAMT,
                'Y' BALFLG,
                'N' CHGFLG,
                Chqser,
                Chqnum,
                Chqdat,
                'N' prtflg,
                '' glcode,
                '007' opbrancd,
                Remarks remark,
                'ST' modcde,
                '' supid2,
                'DUMMY' drcode,
                (SELECT glcode
                   FROM stlbas.stfaccur a
                  WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                        AND actype =
                               (SELECT actype
                                  FROM stlbas.stfacmas
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actnum = e.ActNum
                                       AND acstat NOT IN ('CLS', 'TRF'))
                        AND typcde = 'GEN'
                        AND curcde = 'BDT'
                        AND effdat =
                               (SELECT MAX (effdat)
                                  FROM stlbas.stfaccur b
                                 WHERE     brancd = SUBSTR (e.ActNum, 1, 3)
                                       AND actype = a.actype
                                       AND typcde = 'GEN'
                                       AND curcde = a.curcde
                                       AND effdat <= TRUNC (SYSDATE)))
                   crcode,
                v_oprstamp oprstamp,
                SYSDATE timstamp,
                'Y' glflag,
                'SCRIPT_XLS' refno5,
                '' authflag
           FROM stlbas.emp_sal_trans e
          WHERE debcre = 'C';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20008, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   BEGIN
      SELECT SUM (NVL (DBAMLC, 0)) debit, SUM (NVL (CRAMLC, 0)) credit
        INTO v_debit3, v_credit3
        FROM stfetrand
       WHERE doctyp IN ('DC', 'IT')
         AND DOcnum IN ('007DC999995',
                        '007DC999996',
                        '007IT999995',
                        '007IT999996')
         AND docdat = TRUNC (SYSDATE)
         AND OPBRANCD = '007';
   EXCEPTION
      WHEN OTHERS
      THEN
         raise_application_error (-20012, SQLERRM);
         ROLLBACK;
         GOTO exit_level;
   END;

   IF ROUND (v_debit3, 2) <> ROUND (v_credit3, 2)
   THEN
      raise_application_error (
         -20011,
         'Debit-Credit sum should be same at STFETRAND table, Please check!');
      ROLLBACK;
      GOTO exit_level;
   END IF;

  <<execute_level>>
   IF UPPER (NVL (p_dry_run, 'N')) = 'Y'
   THEN
      ROLLBACK;
   ELSE
      COMMIT;
   END IF;

  <<exit_level>>
   NULL;
END;
