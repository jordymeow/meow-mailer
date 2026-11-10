const path = require("path");
const webpack = require("webpack");
const BundleAnalyzerPlugin = require("webpack-bundle-analyzer")
  .BundleAnalyzerPlugin;
const { CleanWebpackPlugin } = require("clean-webpack-plugin");
const regexNodeModules = /[\\/]node_modules[\\/]/;
const regexNekoUI = /[\\/]neko-ui[\\/]/;

module.exports = function(env, options) {
  const isProduction = options.mode === "production";
  const isAnalysis = env && env.analysis === "true";

  const cleanPlugin = new CleanWebpackPlugin({
    protectWebpackAssets: false,
    cleanOnceBeforeBuildPatterns: ["!app/"],
    cleanAfterEveryBuildPatterns: [
      "!app",
      "!index.js",
      "!vendor.js",
      "*.LICENSE.txt",
      "*.map",
    ],
  });

  // styled-components 6.4 turned off its fast CSSOM injection when `process` is undefined,
  // which it always is in the browser with webpack 5: every style became a text node and
  // admin tab switches took 10-25x longer. Pin it on so no future version can regress.
  const plugins = [ new webpack.DefinePlugin({ SC_DISABLE_SPEEDY: false }) ];
  if (isProduction) {
    plugins.push(cleanPlugin);
  }
  if (isAnalysis) {
    plugins.push(new BundleAnalyzerPlugin());
  }

  const baseConfig = {
    context: __dirname,
    mode: isProduction ? "production" : "development",
    plugins: plugins,
    devtool: isProduction ? false : "source-map",
    externals: {
      react: "React",
      "react-dom": "ReactDOM",
      "@wordpress/i18n": ["wp", "i18n"],
    },
    output: {
      filename: "[name].js",
      path: __dirname + "/app/",
    },
    resolve: {
      alias: {
        "@root": path.resolve(__dirname, "./app/"),
        "@app": path.resolve(__dirname, "./app/js/"),
        "@common": path.resolve(__dirname, "./common/js/"),
        "@neko-ui": path.resolve(__dirname, "../neko-ui/"),
        "styled-components": path.resolve("./node_modules/styled-components"),
      },
    },
    module: {
      rules: [
        {
          test: /\.js$/,
          include: [
            path.resolve(__dirname, "./app/js/"),
            path.resolve(__dirname, "./common/js/"),
            path.resolve(__dirname, "../neko-ui/"),
          ],
          exclude: [path.resolve(__dirname, "node_modules")],
          use: {
            loader: "babel-loader",
            options: {
              presets: ["@babel/preset-env", "@babel/preset-react"],
            },
          },
        },
        {
          test: /\.css$/i,
          use: ["style-loader", "css-loader"],
        },
      ],
    },
  };

  return Object.assign({}, baseConfig, {
    entry: {
      index: "./app/js/index.js",
    },
    cache: { type: "filesystem" },
    optimization: {
      minimize: isProduction ? true : false,
      splitChunks: {
        chunks: "all",
        name: "vendor",
        cacheGroups: {
          vendor: {
            test: function(module) {
              if (module.resource) {
                return (
                  module.context.match(regexNodeModules) ||
                  module.context.match(regexNekoUI)
                );
              }
            },
            name: "vendor",
          },
        },
      },
    },
  });
};
