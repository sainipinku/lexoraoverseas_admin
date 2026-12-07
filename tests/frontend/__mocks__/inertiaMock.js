module.exports = {
  Head: ({ title }) => null,
  Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
  router: { post: jest.fn(), put: jest.fn(), get: jest.fn() },
  useForm: (initial) => ({
    data: initial,
    setData: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    processing: false,
    errors: {},
  }),
  usePage: () => ({ props: {}, url: '/' }),
};
