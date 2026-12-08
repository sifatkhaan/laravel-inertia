import tokens from './design-tokens.json';

const { colors, fonts } = tokens;

/** antd uses the same colours and fonts as the Tailwind design system. */
export const antdTheme = {
  token: {
    colorPrimary: colors.sage[600],
    colorLink: colors.sage[700],
    colorSuccess: colors.sage[600],
    colorWarning: colors.warning.text,
    colorError: colors.danger.text,
    colorInfo: colors.info.text,
    colorText: colors.ink.DEFAULT,
    colorTextSecondary: colors.ink.muted,
    colorBorder: colors.paper[300],
    colorBorderSecondary: colors.paper[200],
    colorBgLayout: colors.paper.DEFAULT,
    fontFamily: fonts.sans.join(', '),
    borderRadius: 6,
    controlHeight: 38,
  },
  components: {
    Layout: {
      siderBg: colors.ink[900],
      headerBg: colors.paper[50],
      headerPadding: '0 20px',
      bodyBg: colors.paper.DEFAULT,
    },
    Menu: {
      darkItemBg: colors.ink[900],
      darkSubMenuItemBg: colors.ink[900],
      darkItemSelectedBg: colors.sage[700],
    },
    Slider: {
      trackBg: colors.sage[500],
      trackHoverBg: colors.sage[600],
      handleColor: colors.sage[600],
      handleActiveColor: colors.sage[700],
    },
    Table: {
      headerBg: colors.paper[200],
    },
    Rate: {
      starColor: colors.clay[500],
    },
  },
};
